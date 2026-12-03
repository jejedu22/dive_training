<?php
namespace App\Tests;

use App\Club\ClubContext;
use App\Entity\{ClubRequest, Diver, Evaluation, Membership, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Site public (mentions légales, demande de club) et droits RGPD : export, effacement du compte, effacement d'un stagiaire, purge. */
class PrivacyTest extends ApiTestCase
{
    private function em(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }

    private function superAdmin(): string
    {
        $c = static::getContainer();
        $u = (new User())->setEmail('root@x.fr')->setName('Root')->setSuperAdmin(true);
        $u->setPassword($c->get(UserPasswordHasherInterface::class)->hashPassword($u, 'pw'));
        $this->em()->persist($u);
        $this->em()->flush();
        return $this->login('root@x.fr');
    }

    private function request(array $over = []): array
    {
        return $this->call('POST', '/api/site/club-requests', $over + ['clubName' => 'Club des Mérous', 'city' => 'Brest', 'affiliation' => 'FFESSM',
            'contactName' => 'Anne Mérou', 'email' => 'Anne@Merou.fr', 'phone' => '06 00 00 00 00', 'message' => 'Bonjour', 'consent' => true, 'website' => '']);
    }

    public function testLegalInfoIsPublic(): void
    {
        $_SERVER['LEGAL_PUBLISHER'] = 'Association Test';
        try {
            [$code, $info] = $this->call('GET', '/api/site/info');
        } finally {
            unset($_SERVER['LEGAL_PUBLISHER']);
        }
        $this->assertSame(200, $code);
        $this->assertSame('Association Test', $info['publisher']['name']);
        $this->assertNull($info['host']['name']);
        $this->assertContains('FFESSM', $info['affiliations']);
    }

    public function testClubRequestFlow(): void
    {
        // public, avec consentement ; le champ piège rempli est ignoré sans le dire
        $this->assertSame(400, $this->request(['consent' => false])[0]);
        $this->assertSame(400, $this->request(['email' => 'pas-un-email'])[0]);
        $this->assertSame(400, $this->request(['clubName' => ''])[0]);
        $this->assertSame(201, $this->request(['website' => 'http://spam'])[0]);
        $this->assertSame(0, $this->em()->getRepository(ClubRequest::class)->count([]));
        $this->assertSame(201, $this->request()[0]);
        $this->assertSame(201, $this->request()[0]);
        $this->assertSame(201, $this->request()[0]);
        $this->assertSame(429, $this->request()[0], 'trois demandes par e-mail et par jour');

        // réservé au super administrateur
        $this->assertSame(403, $this->call('GET', '/api/clubs/requests', null, $this->ref)[0]);
        $root = $this->superAdmin();
        [$code, $list] = $this->call('GET', '/api/clubs/requests', null, $root);
        $this->assertSame(200, $code);
        $this->assertCount(3, $list);
        $this->assertSame('anne@merou.fr', $list[0]['email']);
        $this->assertSame('new', $list[0]['status']);

        // refus, remise en attente, suppression
        [, $r] = $this->call('PUT', "/api/clubs/requests/{$list[1]['id']}", ['status' => 'rejected'], $root);
        $this->assertSame('rejected', $r['status']);
        $this->assertSame('Root', $r['handledBy']);
        $this->assertSame(204, $this->call('DELETE', "/api/clubs/requests/{$list[2]['id']}", null, $root)[0]);

        // acceptation : création du club à partir de la demande
        [$code, $club] = $this->call('POST', '/api/clubs', ['name' => 'Club des Mérous', 'requestId' => $list[0]['id'],
            'admin' => ['email' => 'anne@merou.fr', 'name' => 'Anne Mérou', 'password' => 'motdepasse1']], $root);
        $this->assertSame(201, $code);
        [, $list] = $this->call('GET', '/api/clubs/requests', null, $root);
        $accepted = array_values(array_filter($list, fn ($x) => $x['id'] === $r['id'] - 1 || $x['status'] === 'accepted'))[0];
        $this->assertSame('accepted', $accepted['status']);
        $this->assertSame($club['id'], $accepted['club']['id']);
        // une demande traitée ne peut pas servir deux fois
        $this->assertSame(400, $this->call('POST', '/api/clubs', ['name' => 'Autre', 'requestId' => $accepted['id'], 'admin' => ['email' => 'z@z.fr', 'name' => 'Z', 'password' => 'motdepasse1']], $root)[0]);
        $this->assertSame(409, $this->call('PUT', "/api/clubs/requests/{$accepted['id']}", ['status' => 'rejected'], $root)[0]);
    }

    public function testExportMyData(): void
    {
        $this->sectionFor('Section A');
        [$code, $data] = $this->call('GET', '/api/me/export', null, $this->inst);
        $this->assertSame(200, $code);
        $this->assertSame('inst@x.fr', $data['account']['email']);
        $this->assertSame('Club test', $data['clubs'][0]['club']);
        $this->assertSame([['club' => 'Club test', 'section' => 'Section A', 'manager' => true]], $data['sections']);
        $this->assertArrayHasKey('evaluations', $data['activity']);
    }

    public function testDeleteMyAccount(): void
    {
        $sec = $this->sectionFor('Section A');
        [, $t] = $this->call('POST', '/api/trainees', ['firstName' => 'Léo', 'lastName' => 'B', 'curriculum' => 'N1', 'sectionId' => $sec['id']], $this->inst);
        $this->assertSame(201, $this->call('POST', "/api/enrolments/{$t['enrolments'][0]['id']}/evaluations", ['skills' => ['N1.ventiler.masque'], 'status' => 'ECA', 'place' => 'pool'], $this->inst)[0]);

        $this->assertSame(400, $this->call('DELETE', '/api/me', ['password' => 'faux'], $this->inst)[0]);
        $this->assertSame(204, $this->call('DELETE', '/api/me', ['password' => 'pw'], $this->inst)[0]);
        $em = $this->em();
        $em->clear();
        static::getContainer()->get(ClubContext::class)->unfiltered(function () use ($em) {
            $this->assertNull($em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr']));
            // l'évaluation reste dans le livret, sans auteur
            $ev = $em->getRepository(Evaluation::class)->findAll();
            $this->assertCount(1, $ev);
            $this->assertNull($ev[0]->getInstructor());
        });
        $this->assertSame(401, $this->call('POST', '/api/login_check', ['email' => 'inst@x.fr', 'password' => 'pw'])[0]);
    }

    public function testLastAdminCannotDeleteAccount(): void
    {
        $c = static::getContainer();
        $adm = (new User())->setEmail('adm@x.fr')->setName('Adm')->setRoles(['ROLE_ADMIN']);
        $adm->setPassword($c->get(UserPasswordHasherInterface::class)->hashPassword($adm, 'pw'));
        $this->em()->persist($adm);
        $this->em()->flush();
        $token = $this->login('adm@x.fr');
        [$code, $err] = $this->call('DELETE', '/api/me', ['password' => 'pw'], $token);
        $this->assertSame(409, $code);
        $this->assertStringContainsString('seul administrateur', $err['message'] ?? $err['detail'] ?? '');
    }

    public function testDeleteTrainee(): void
    {
        $sec = $this->sectionFor('Section A');
        [, $t] = $this->call('POST', '/api/trainees', ['firstName' => 'Léo', 'lastName' => 'B', 'curriculum' => 'N1', 'sectionId' => $sec['id']], $this->inst);
        $this->call('POST', "/api/enrolments/{$t['enrolments'][0]['id']}/evaluations", ['skills' => ['N1.ventiler.masque'], 'status' => 'ECA', 'place' => 'pool'], $this->inst);
        $this->call('POST', "/api/trainees/{$t['id']}/links", ['days' => 30], $this->ref);
        // encadrant de la section : pas le droit d'effacer définitivement
        $this->assertSame(403, $this->call('DELETE', "/api/trainees/{$t['id']}", null, $this->inst)[0]);
        $this->assertSame(204, $this->call('DELETE', "/api/trainees/{$t['id']}", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('GET', "/api/trainees/{$t['id']}", null, $this->ref)[0]);
        $this->assertSame(0, $this->em()->getRepository(Evaluation::class)->count([]));
    }

    public function testPurge(): void
    {
        $em = $this->em();
        $old = new Diver();
        $old->setFirstName('Ancien')->setLastName('A')->setArchived(true);
        $recent = new Diver();
        $recent->setFirstName('Récent')->setLastName('R')->setArchived(true);
        $em->persist($old);
        $em->persist($recent);
        $req = new ClubRequest('Vieux club', 'X', 'x@x.fr');
        $em->persist($req);
        $em->flush();
        $conn = $em->getConnection();
        $conn->executeStatement('UPDATE diver SET archived_at = ? WHERE id = ?', [(new \DateTimeImmutable('-4 years'))->format('Y-m-d H:i:s'), $old->getId()]);
        $conn->executeStatement('UPDATE club_request SET created_at = ?', [(new \DateTimeImmutable('-2 years'))->format('Y-m-d H:i:s')]);

        $app = new Application(static::$kernel);
        $tester = new CommandTester($app->find('app:rgpd:purge'));
        $tester->execute(['--dry-run' => true]);
        $this->assertStringContainsString('1 élèves archivés', $tester->getDisplay());
        $all = fn () => static::getContainer()->get(ClubContext::class)->unfiltered(fn () => $em->getRepository(Diver::class)->findAll());
        $em->clear();
        $this->assertCount(2, $all());

        $tester->execute([]);
        $this->assertStringContainsString('1 demandes de club', $tester->getDisplay());
        $em->clear();
        $this->assertSame(['Récent'], array_map(fn (Diver $d) => $d->getFirstName(), $all()));
        $this->assertSame(0, $em->getRepository(ClubRequest::class)->count([]));
    }
}
