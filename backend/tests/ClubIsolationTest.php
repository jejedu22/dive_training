<?php
namespace App\Tests;

use App\Club\{ClubContext, ClubService};
use App\Entity\{Club, Membership, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Clubs indépendants : aucune donnée d'un club n'est visible ni modifiable depuis un autre. */
class ClubIsolationTest extends ApiTestCase
{
    private Club $other;
    private string $bob; // administrateur du club B

    protected function setUp(): void
    {
        parent::setUp();
        $c = static::getContainer();
        $this->other = $c->get(ClubService::class)->create('Club B');
        $c->get(ClubContext::class)->enter($this->other);
        $em = $c->get(EntityManagerInterface::class);
        $bob = (new User())->setEmail('bob@b.fr')->setName('Bob');
        $bob->setPassword($c->get(UserPasswordHasherInterface::class)->hashPassword($bob, 'pw'));
        $bob->setRoles(['ROLE_ADMIN']);
        $em->persist($bob);
        $em->flush();
        $this->bob = $this->login('bob@b.fr');
    }

    public function testDataOfAnotherClubIsInvisible(): void
    {
        $b = $this->other->getId();
        // données du club B
        $pool = $this->call('POST', '/api/pools', ['name' => 'Piscine B', 'lanes' => [['name' => 'L1']]], $this->bob)[1];
        $sec = $this->call('POST', '/api/sections', ['name' => 'Section B'], $this->bob)[1];
        $slot = $this->call('POST', '/api/slots', ['label' => 'Créneau B', 'weekdays' => [1], 'startTime' => '20:00', 'endTime' => '22:00'], $this->bob)[1];
        [, $t] = $this->call('POST', '/api/trainees', ['firstName' => 'Zoé', 'lastName' => 'B', 'curriculum' => 'N1'], $this->bob);
        [, $f] = $this->call('POST', "/api/enrolments/{$t['enrolments'][0]['id']}/evaluations", ['skills' => ['N1.ventiler.masque'], 'status' => 'ECA', 'place' => 'pool'], $this->bob);
        $ev = $f['enrolments'][0]['evaluations'][0]['id'];
        [, $link] = $this->call('POST', '/api/share-links', ['label' => 'B'], $this->bob);
        $bobId = $this->userId('bob@b.fr');

        // le référent du club A ne voit rien du club B…
        $this->assertSame([], $this->call('GET', '/api/pools', null, $this->ref)[1]);
        $this->assertSame([], $this->call('GET', '/api/sections', null, $this->ref)[1]);
        $this->assertSame([], $this->call('GET', '/api/slots', null, $this->ref)[1]);
        $this->assertSame([], $this->call('GET', '/api/trainees', null, $this->ref)[1]);
        $this->assertSame([], $this->call('GET', '/api/share-links', null, $this->ref)[1]);
        $this->assertNotContains('bob@b.fr', array_column($this->call('GET', '/api/instructors', null, $this->ref)[1], 'name'));
        // … ni par identifiant direct (lecture, modification, suppression)
        $this->assertSame(404, $this->call('GET', "/api/sections/{$sec['id']}", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('PUT', "/api/sections/{$sec['id']}", ['name' => 'Piraté'], $this->ref)[0]);
        $this->assertSame(404, $this->call('PUT', "/api/pools/{$pool['id']}", ['name' => 'Piraté'], $this->ref)[0]);
        $this->assertSame(404, $this->call('DELETE', "/api/slots/{$slot['id']}", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('GET', "/api/trainees/{$t['id']}", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('DELETE', "/api/evaluations/$ev", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('DELETE', "/api/share-links/{$link['id']}", null, $this->ref)[0]);
        $this->assertSame(404, $this->call('PUT', "/api/slots/{$slot['id']}/dates/2027-02-08/director", ['userId' => $this->userId('inst@x.fr')], $this->ref)[0]);
        // ni en demandant le club B dans l'en-tête (il n'en est pas membre : club A conservé)
        $this->assertSame([], $this->call('GET', '/api/sections', null, $this->ref, $b)[1]);
        // les administrateurs ne gèrent que les comptes de leur club
        $this->assertSame(404, $this->call('PUT', '/api/users/' . $this->userId('ref@x.fr'), ['roles' => ['ROLE_ADMIN']], $this->bob)[0], 'B ne touche pas un compte de A');
        $this->assertSame(403, $this->call('GET', '/api/users', null, $this->ref)[0], 'ref n\'est pas administrateur');
        $adminA = $this->adminA();
        $this->assertSame(404, $this->call('PUT', "/api/users/$bobId", ['name' => 'Piraté'], $adminA)[0]);
        $this->assertSame(404, $this->call('POST', "/api/users/$bobId/impersonate", null, $adminA)[0]);
        $this->assertNotContains('bob@b.fr', array_column($this->call('GET', '/api/users', null, $adminA)[1], 'email'));

        // le lien de partage du club B ne montre que le club B
        [, $p] = $this->call('GET', "/api/public/{$link['token']}/planning?from=2027-02-08T00:00:00%2B01:00&to=2027-02-09T00:00:00%2B01:00");
        $this->assertSame(['Créneau B'], array_column($p['occurrences'], 'label'));
    }

    public function testCurriculaAreClonedPerClub(): void
    {
        // les deux clubs ont leurs cursus ; une modification dans A ne touche pas B
        [, $c] = $this->call('GET', '/api/curricula/N1', null, $this->ref);
        $this->assertSame('mft', $c['origin']);
        $def = $c['definition'];
        $def['delayMonths'] = 18;
        $def['competencies'] = array_map(fn ($x) => ['skills' => array_map(fn ($k, $l) => ['key' => $k, 'label' => $l], array_keys($x['skills']), $x['skills'])] + $x, $def['competencies']);
        $this->assertSame(200, $this->call('PUT', '/api/curricula/N1', $def, $this->ref)[0]);
        $this->assertSame(18, $this->call('GET', '/api/curricula/N1', null, $this->ref)[1]['definition']['delayMonths']);
        [, $cb] = $this->call('GET', '/api/curricula/N1', null, $this->bob);
        $this->assertSame([15, 'mft'], [$cb['definition']['delayMonths'], $cb['origin']]);
        // cursus créé dans B : absent de A
        $this->call('POST', '/api/curricula', ['code' => 'NX', 'name' => 'Nitrox', 'copyFrom' => 'N1'], $this->bob);
        $this->assertNotContains('NX', array_column($this->call('GET', '/api/mft', null, $this->ref)[1]['curricula'], 'code'));
        $this->assertContains('NX', array_column($this->call('GET', '/api/mft', null, $this->bob)[1]['curricula'], 'code'));
    }

    public function testMemberOfTwoClubsAndSuperAdmin(): void
    {
        $a = $this->club->getId();
        $b = $this->other->getId();
        // inst rejoint le club B avec le droit Planning (il reste simple encadrant dans A)
        [$code, $r] = $this->call('POST', '/api/users', ['email' => 'inst@x.fr', 'name' => 'ignoré', 'roles' => ['ROLE_PLANNING']], $this->bob);
        $this->assertSame([201, true, 'inst@x.fr'], [$code, $r['joined'], $r['name']], 'compte existant rattaché, nom inchangé');
        [, $me] = $this->call('GET', '/api/me', null, $this->inst);
        $this->assertEqualsCanonicalizing(['Club test', 'Club B'], array_column($me['clubs'], 'name'));
        [, $meA] = $this->call('GET', '/api/me', null, $this->inst, $a);
        [, $meB] = $this->call('GET', '/api/me', null, $this->inst, $b);
        $this->assertSame([false, 'Club test'], [$meA['planning'], $meA['club']['name']]);
        $this->assertSame([true, 'Club B'], [$meB['planning'], $meB['club']['name']]);
        $this->assertSame(403, $this->call('POST', '/api/pools', ['name' => 'X', 'lanes' => [['name' => 'L1']]], $this->inst, $a)[0]);
        $this->assertSame(201, $this->call('POST', '/api/pools', ['name' => 'X', 'lanes' => [['name' => 'L1']]], $this->inst, $b)[0]);
        // un administrateur de club ne modifie pas les données personnelles d'un compte partagé avec un autre club
        $instId = $this->userId('inst@x.fr');
        [$code, $r] = $this->call('PUT', "/api/users/$instId", ['name' => 'Renommé'], $this->bob);
        $this->assertSame(403, $code);
        $this->assertStringContainsString('autres clubs', $r['message']);
        $this->assertSame(200, $this->call('PUT', "/api/users/$instId", ['roles' => ['ROLE_TRAINING'], 'dp' => true], $this->bob)[0], 'droits du club : oui');
        // désactivé dans B seulement : garde l'accès à A
        $this->call('PUT', "/api/users/$instId", ['active' => false], $this->bob);
        [, $me] = $this->call('GET', '/api/me', null, $this->inst, $b);
        $this->assertSame(['Club test'], array_column($me['clubs'], 'name'));
        $this->assertSame('Club test', $me['club']['name']);

        // super administrateur : tous les clubs, tous les droits, sans être membre
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $super = (new User())->setEmail('super@x.fr')->setName('Super')->setSuperAdmin(true);
        $super->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($super, 'pw'));
        $em->persist($super);
        $em->flush();
        $st = $this->login('super@x.fr');
        [, $me] = $this->call('GET', '/api/me', null, $st, $b);
        $this->assertSame([true, true, 'Club B'], [$me['superAdmin'], $me['admin'], $me['club']['name']]);
        $this->assertCount(2, $me['clubs']);
        $this->assertContains('bob@b.fr', array_column($this->call('GET', '/api/users', null, $st, $b)[1], 'email'));
        $this->assertSame('Piscine super', $this->call('POST', '/api/pools', ['name' => 'Piscine super', 'lanes' => [['name' => 'L1']]], $st, $a)[1]['name']);
        $this->assertContains('Piscine super', array_column($this->call('GET', '/api/pools', null, $this->ref)[1], 'name'));
    }

    /** Promeut ref administrateur du club A et renvoie son jeton. */
    private function adminA(): string
    {
        $c = static::getContainer();
        $c->get(ClubContext::class)->enter($c->get(EntityManagerInterface::class)->find(Club::class, $this->club->getId()));
        $u = $c->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr']);
        $u->setRoles(['ROLE_ADMIN']);
        $c->get(EntityManagerInterface::class)->flush();
        return $this->login('ref@x.fr');
    }

    public function testSuperAdminManagesClubs(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $super = (new User())->setEmail('super@x.fr')->setName('Super')->setSuperAdmin(true);
        $super->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($super, 'pw'));
        $em->persist($super);
        $em->flush();
        $st = $this->login('super@x.fr');

        $this->assertSame(403, $this->call('GET', '/api/clubs', null, $this->bob)[0], 'administrateur de club : non');
        [, $list] = $this->call('GET', '/api/clubs', null, $st);
        $this->assertSame(['Club B', 'Club test'], array_column($list, 'name'));
        $this->assertSame(['Bob'], array_values(array_filter($list, fn ($c) => $c['name'] === 'Club B'))[0]['admins']);

        // nouveau club avec un nouvel administrateur : cursus copiés, l'administrateur s'y connecte
        $this->assertSame(400, $this->call('POST', '/api/clubs', ['name' => 'Club C', 'admin' => ['email' => 'chef@c.fr']], $st)[0], 'mot de passe requis');
        [$code, $c] = $this->call('POST', '/api/clubs', ['name' => 'Club C', 'admin' => ['email' => 'chef@c.fr', 'name' => 'Chef C', 'password' => 'motdepasse']], $st);
        $this->assertSame([201, 'Club C', ['Chef C']], [$code, $c['name'], $c['admins']]);
        $this->assertSame(409, $this->call('POST', '/api/clubs', ['name' => 'Club C', 'admin' => ['email' => 'x@c.fr', 'name' => 'X', 'password' => 'motdepasse']], $st)[0], 'nom déjà pris');
        $chef = $this->login('chef@c.fr', 'motdepasse');
        [, $me] = $this->call('GET', '/api/me', null, $chef);
        $this->assertSame(['Club C', true], [$me['club']['name'], $me['admin']]);
        $this->assertCount(4, $this->call('GET', '/api/mft', null, $chef)[1]['curricula']);
        // administrateur existant (Bob) rattaché à un autre nouveau club : il a alors deux clubs
        [, $d] = $this->call('POST', '/api/clubs', ['name' => 'Club D', 'admin' => ['email' => 'bob@b.fr']], $st);
        $this->assertTrue($d['adminJoined']);
        $this->assertCount(2, $this->call('GET', '/api/me', null, $this->bob)[1]['clubs']);

        // renommer, archiver : un club archivé n'est plus accessible à ses membres
        $this->assertSame('Club C bis', $this->call('PUT', "/api/clubs/{$c['id']}", ['name' => 'Club C bis'], $st)[1]['name']);
        $this->call('PUT', "/api/clubs/{$c['id']}", ['archived' => true], $st);
        $this->assertSame(401, $this->call('POST', '/api/login_check', ['email' => 'chef@c.fr', 'password' => 'motdepasse'])[0], 'plus aucun club actif');
        [, $me] = $this->call('GET', '/api/me', null, $st, $c['id']);
        $this->assertSame('Club C bis', $me['club']['name'], 'le super administrateur y accède encore');
    }
}
