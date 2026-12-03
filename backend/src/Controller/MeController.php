<?php
namespace App\Controller;

use App\Club\ClubContext;
use App\Entity\{Club, DiveDirector, Evaluation, Membership, Section, ShareLink, TeachingSession, User};
use App\Privacy\Eraser;
use App\Security\Impersonation;
use App\Service\{Presenter, UserManager};
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException, ConflictHttpException};
use Symfony\Component\Routing\Attribute\Route;

/** Le compte de l'utilisateur connecté : profil, préférences, mot de passe. */
#[Route('/api/me')]
class MeController extends ApiController
{
    #[Route('', methods: 'GET')]
    public function me(Impersonation $impersonation, ClubContext $clubs): JsonResponse
    {
        // session « voir en tant que » : nom de l'administrateur, pour le bandeau
        $by = $impersonation->impersonatorUser();
        $club = ClubContext::club();
        return $this->json(Presenter::user($this->getUser(), true) + ($by ? ['impersonatedBy' => $by->getName()] : []) + [
            // clubs accessibles (sélecteur de club) et club courant
            'clubs' => array_map(fn (Club $c) => ['id' => $c->getId(), 'name' => $c->getName(), 'archived' => $c->isArchived()], $clubs->clubsOf($this->getUser())),
            'club' => $club ? ['id' => $club->getId(), 'name' => $club->getName()] : null,
        ]);
    }

    /**
     * Profil et préférences : {"name","email","phone","avatarColor","preferences":{"homePage","planningView","onlyMine"}}
     * Changer d'e-mail demande le mot de passe actuel ("currentPassword") et renvoie un nouveau jeton
     * (l'e-mail est l'identifiant de connexion : l'ancien jeton n'est plus valable).
     */
    #[Route('', methods: 'PUT')]
    public function update(Request $req, UserManager $users, EntityManagerInterface $em, JWTTokenManagerInterface $jwt): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $d = $this->body($req);
        $wantsNewEmail = isset($d['email']) && mb_strtolower(trim((string) $d['email'])) !== $user->getEmail();
        if ($wantsNewEmail && !$users->isPasswordValid($user, (string) ($d['currentPassword'] ?? ''))) {
            throw new BadRequestHttpException('Indiquez votre mot de passe actuel pour changer d\'e-mail');
        }
        $emailChanged = $users->updateProfile($user, array_intersect_key($d, array_flip(['name', 'email', 'phone', 'avatarColor', 'preferences'])));
        $em->flush();
        $data = Presenter::user($user, true);
        if ($emailChanged) $data['token'] = $jwt->create($user);
        return $this->json($data);
    }

    /** {"currentPassword":"…","newPassword":"…"} */
    #[Route('/password', methods: 'PUT')]
    public function password(Request $req, UserManager $users, EntityManagerInterface $em): JsonResponse
    {
        $d = $this->body($req);
        $this->required($d, 'currentPassword', 'newPassword');
        $user = $this->getUser();
        if (!$users->isPasswordValid($user, $d['currentPassword'])) throw new BadRequestHttpException('Mot de passe actuel incorrect');
        $users->setPassword($user, $d['newPassword']);
        $em->flush();
        return $this->json(Presenter::user($user, true));
    }

    /**
     * Droit d'accès et à la portabilité (RGPD, art. 15 et 20) : toutes les données personnelles du compte, dans tous ses clubs, en JSON.
     * Les fiches des stagiaires évalués ne sont pas incluses (ce sont les données des stagiaires) : seul le nombre d'évaluations l'est.
     */
    #[Route('/export', methods: 'GET')]
    public function export(ClubContext $clubs, EntityManagerInterface $em): JsonResponse
    {
        /** @var User $u */
        $u = $this->getUser();
        $date = fn (?\DateTimeInterface $d, string $f = \DATE_ATOM) => $d?->format($f);
        $data = $clubs->unfiltered(fn () => [
            'exportedAt' => $date(new \DateTimeImmutable()),
            'account' => ['name' => $u->getName(), 'email' => $u->getEmail(), 'phone' => $u->getPhone(), 'avatarColor' => $u->getAvatarColor(),
                'level' => $u->getLevel(), 'tsi' => $u->isTsi(), 'superAdmin' => $u->isSuperAdmin(), 'active' => $u->isActive(),
                'preferences' => $u->getPreferences(), 'createdAt' => $date($u->getCreatedAt()), 'lastLoginAt' => $date($u->getLastLoginAt())],
            'clubs' => array_map(fn (Membership $m) => ['club' => $m->getClub()->getName(), 'roles' => $m->getRoles(), 'dp' => $m->isDp(),
                'canIssue' => $m->canIssue(), 'active' => $m->isActive(), 'since' => $date($m->getCreatedAt())], $u->getMemberships()->toArray()),
            'sections' => array_values(array_map(fn (Section $s) => ['club' => $s->getClub()->getName(), 'section' => $s->getName(), 'manager' => $s->getManager() === $u],
                array_filter($em->getRepository(Section::class)->findAll(), fn (Section $s) => $s->hasInstructor($u) || $s->getManager() === $u))),
            'diveDirector' => array_map(fn (DiveDirector $d) => ['club' => $d->getSlot()->getClub()->getName(), 'date' => $date($d->getDate(), 'Y-m-d'),
                'slot' => $d->getSlot()->getLabel() ?: $d->getSlot()->describe()], $em->getRepository(DiveDirector::class)->findBy(['user' => $u], ['date' => 'ASC'])),
            'activity' => [
                'evaluations' => $em->getRepository(Evaluation::class)->count(['instructor' => $u]),
                'teachingSessions' => $em->getRepository(TeachingSession::class)->count(['instructor' => $u]),
                'shareLinks' => $em->getRepository(ShareLink::class)->count(['createdBy' => $u]),
            ],
        ]);
        $res = $this->json($data);
        $res->headers->set('Content-Disposition', 'attachment; filename="dive-training-mes-donnees.json"');
        return $res;
    }

    /**
     * Droit à l'effacement : supprime définitivement le compte, {"password":"…"}.
     * Les évaluations et séances restent dans les livrets des stagiaires, avec le nom de l'encadrant (traçabilité des validations) mais sans lien vers le compte.
     * Refusé pour le dernier administrateur actif d'un club et pour le dernier super administrateur.
     */
    #[Route('', methods: 'DELETE')]
    public function delete(Request $req, UserManager $users, ClubContext $clubs, EntityManagerInterface $em, Eraser $eraser): JsonResponse
    {
        /** @var User $u */
        $u = $this->getUser();
        if (!$users->isPasswordValid($u, (string) ($this->body($req)['password'] ?? ''))) throw new BadRequestHttpException('Mot de passe incorrect');
        $clubs->unfiltered(function () use ($u, $em) {
            if ($u->isSuperAdmin() && $em->getRepository(User::class)->count(['superAdmin' => true, 'active' => true]) <= 1) {
                throw new ConflictHttpException('Vous êtes le seul super administrateur : désignez-en un autre avant de supprimer votre compte');
            }
            foreach ($u->getMemberships() as $m) {
                if (!$m->isActive() || !$m->has('ROLE_ADMIN') || $m->getClub()->isArchived()) continue;
                $admins = array_filter($em->getRepository(Membership::class)->findBy(['club' => $m->getClub(), 'active' => true]),
                    fn (Membership $x) => $x->has('ROLE_ADMIN') && $x->getUser()->isActive());
                if (count($admins) <= 1) throw new ConflictHttpException(sprintf('Vous êtes le seul administrateur de « %s » : désignez-en un autre avant de supprimer votre compte', $m->getClub()->getName()));
            }
        });
        $clubs->unfiltered(fn () => $eraser->eraseUser($u));
        return $this->json(null, 204);
    }
}
