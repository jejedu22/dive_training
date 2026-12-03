<?php
namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** « Voir en tant que » : administrateurs seulement, lecture seule. */
class ImpersonationTest extends ApiTestCase
{
    public function testImpersonation(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr'])->setRoles(['ROLE_ADMIN'])->setName('Admin');
        $em->getRepository(User::class)->findOneBy(['email' => 'inst2@x.fr'])->setActive(false);
        $em->flush();
        $admin = $this->login('ref@x.fr');
        $users = [];
        foreach ($em->getRepository(User::class)->findAll() as $u) $users[$u->getEmail()] = $u->getId();

        $this->assertSame(403, $this->call('POST', "/api/users/{$users['ref@x.fr']}/impersonate", null, $this->inst)[0], 'administrateurs seulement');
        $this->assertSame(400, $this->call('POST', "/api/users/{$users['ref@x.fr']}/impersonate", null, $admin)[0], 'soi-même');
        $this->assertSame(400, $this->call('POST', "/api/users/{$users['inst2@x.fr']}/impersonate", null, $admin)[0], 'compte désactivé');

        [$code, $r] = $this->call('POST', "/api/users/{$users['inst@x.fr']}/impersonate", null, $admin);
        $this->assertSame(200, $code);
        $as = $r['token'];
        // on voit l'application comme l'encadrant
        [, $me] = $this->call('GET', '/api/me', null, $as);
        $this->assertSame(['inst@x.fr', false, 'Admin'], [$me['email'], $me['admin'], $me['impersonatedBy']]);
        $this->assertSame(403, $this->call('GET', '/api/users', null, $as)[0], 'droits de l\'encadrant, pas de l\'administrateur');
        $this->assertSame(200, $this->call('GET', '/api/sections', null, $as)[0]);
        // lecture seule
        [$code, $r] = $this->call('POST', '/api/sections', ['name' => 'X'], $as);
        $this->assertSame(403, $code);
        $this->assertStringContainsString('lecture seule', $r['message']);
        $this->assertSame(403, $this->call('PUT', '/api/me', ['name' => 'Pirate'], $as)[0]);
        $this->assertSame(403, $this->call('POST', "/api/users/{$users['inst@x.fr']}/impersonate", null, $as)[0], 'pas d\'enchaînement');
        // la session normale de l'administrateur n'est pas touchée
        [, $me] = $this->call('GET', '/api/me', null, $admin);
        $this->assertArrayNotHasKey('impersonatedBy', $me);
        $this->assertSame(201, $this->call('POST', '/api/sections', ['name' => 'Y'], $admin)[0]);
    }
}
