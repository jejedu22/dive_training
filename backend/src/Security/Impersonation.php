<?php
namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Authenticator\Token\JWTPostAuthenticationToken;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * « Voir en tant que » (administrateurs) : un jeton de connexion au nom d'un autre encadrant, qui porte
 * l'identifiant de l'administrateur (claim « impersonator »), valable 1 heure.
 * Ces sessions sont en LECTURE SEULE : toute requête de modification est refusée.
 */
final class Impersonation
{
    public const TTL = 3600;
    private ?string $cached = null;
    private bool $resolved = false;

    public function __construct(private TokenStorageInterface $tokens, private JWTTokenManagerInterface $jwt, private EntityManagerInterface $em, private LoggerInterface $logger) {}

    /** Jeton « en tant que » pour $target, émis par $admin. */
    public function start(User $admin, User $target): string
    {
        if (!$admin->isAdmin()) throw new BadRequestHttpException('Réservé aux administrateurs');
        if ($this->impersonator()) throw new BadRequestHttpException('Revenez d\'abord à votre compte');
        if ($target === $admin) throw new BadRequestHttpException('C\'est votre propre compte');
        if (!$target->isActive()) throw new BadRequestHttpException('Ce compte est désactivé');
        $this->logger->notice('Voir en tant que : {admin} affiche l\'application comme {target}', ['admin' => $admin->getEmail(), 'target' => $target->getEmail()]);
        return $this->jwt->createFromPayload($target, ['impersonator' => $admin->getEmail(), 'exp' => time() + self::TTL]);
    }

    /** E-mail de l'administrateur si la requête vient d'une session « en tant que », sinon null. */
    public function impersonator(): ?string
    {
        if ($this->resolved) return $this->cached;
        $token = $this->tokens->getToken();
        if (!$token instanceof JWTPostAuthenticationToken) return null; // pas encore authentifié : ne pas mémoriser
        $this->resolved = true;
        try {
            $this->cached = $this->jwt->parse($token->getCredentials())['impersonator'] ?? null;
        } catch (\Throwable) {
            $this->cached = null;
        }
        return $this->cached;
    }

    public function impersonatorUser(): ?User
    {
        $email = $this->impersonator();
        return $email ? $this->em->getRepository(User::class)->findOneBy(['email' => $email]) : null;
    }

    /**
     * Après le pare-feu (priorité 8) : lecture seule pour
     *  - les sessions « voir en tant que » ;
     *  - les comptes de consultation (sauf leur propre profil et mot de passe).
     */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
    public function readOnly(RequestEvent $event): void
    {
        $req = $event->getRequest();
        $path = $req->getPathInfo();
        if (!$event->isMainRequest() || !str_starts_with($path, '/api/') || in_array($req->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) return;
        if ($this->impersonator()) {
            $event->setResponse(new JsonResponse(['code' => 403, 'message' => 'Mode « voir en tant que » : lecture seule. Revenez à votre compte pour modifier.'], 403));
            return;
        }
        $user = $this->tokens->getToken()?->getUser();
        if ($user instanceof User && $user->isViewer() && !preg_match('#^/api/me(/password)?$#', $path)) {
            $event->setResponse(new JsonResponse(['code' => 403, 'message' => 'Compte de consultation : lecture seule.'], 403));
        }
    }
}
