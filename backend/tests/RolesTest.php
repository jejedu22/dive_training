<?php
namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Droits cumulables (Planning, Pédagogie, Administration), responsable de section, compte de consultation. */
class RolesTest extends ApiTestCase
{
    private function account(string $email, array $roles): string
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $u = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        $u->setRoles($roles);
        $em->flush();
        return $this->login($email);
    }

    public function testPlanningAndTrainingAreSeparate(): void
    {
        $planner = $this->account('inst2@x.fr', ['ROLE_PLANNING']);
        $teacher = $this->account('ref@x.fr', ['ROLE_TRAINING']);
        [, $me] = $this->call('GET', '/api/me', null, $planner);
        $this->assertSame([true, false, false, false], [$me['planning'], $me['training'], $me['admin'], $me['viewer']]);

        // Planning : créneaux, bassins ; pas les cursus
        $this->assertSame(201, $this->call('POST', '/api/pools', ['name' => 'Fosse', 'lanes' => [['name' => 'L1']]], $planner)[0]);
        $this->assertSame(201, $this->call('POST', '/api/slots', ['weekdays' => [1], 'startTime' => '20:00', 'endTime' => '22:00'], $planner)[0]);
        $this->assertSame(403, $this->call('GET', '/api/curricula', null, $planner)[0]);
        // Pédagogie : cursus ; pas le planning
        $this->assertSame(200, $this->call('GET', '/api/curricula', null, $teacher)[0]);
        $this->assertSame(403, $this->call('POST', '/api/slots', ['weekdays' => [2], 'startTime' => '20:00', 'endTime' => '22:00'], $teacher)[0]);
        $this->assertSame(403, $this->call('POST', '/api/share-links', [], $teacher)[0]);
        // ni l'un ni l'autre ne gère les comptes
        $this->assertSame(403, $this->call('GET', '/api/users', null, $planner)[0]);
        $this->assertSame(403, $this->call('GET', '/api/users', null, $teacher)[0]);
    }

    public function testSectionPermissions(): void
    {
        $instId = $this->userId('inst@x.fr');
        $inst2Id = $this->userId('inst2@x.fr');
        $inst2 = $this->login('inst2@x.fr');
        // un encadrant ne crée pas de section
        $this->assertSame(403, $this->call('POST', '/api/sections', ['name' => 'X'], $this->inst)[0]);
        // Pédagogie crée la section et nomme inst responsable (il devient encadrant)
        [, $s] = $this->call('POST', '/api/sections', ['name' => 'Niveau 1', 'managerId' => $instId], $this->ref);
        $this->assertSame(['id' => $instId, 'name' => 'inst@x.fr'], $s['manager']);
        $this->assertSame([$instId], array_column($s['instructors'], 'id'));

        // le responsable choisit ses encadrants ; un autre encadrant ne touche pas à la section
        $this->assertSame(403, $this->call('PUT', "/api/sections/{$s['id']}", ['name' => 'Piraté'], $inst2)[0]);
        $this->assertSame(403, $this->call('POST', "/api/sections/{$s['id']}/instructors", ['userId' => $inst2Id], $inst2)[0]);
        $this->assertSame(200, $this->call('POST', "/api/sections/{$s['id']}/instructors", ['userId' => $inst2Id], $this->inst)[0]);
        // inst2, encadrant de la section, gère les élèves et le nom, mais pas les encadrants ni le responsable
        $this->assertSame(200, $this->call('PUT', "/api/sections/{$s['id']}", ['name' => 'Niveau 1 – lundi'], $inst2)[0]);
        $this->assertSame(403, $this->call('PUT', "/api/sections/{$s['id']}", ['managerId' => $inst2Id], $inst2)[0]);
        $this->assertSame(403, $this->call('DELETE', "/api/sections/{$s['id']}/instructors/{$instId}", null, $inst2)[0]);
        [, $d] = $this->call('POST', '/api/divers', ['firstName' => 'Léa', 'lastName' => 'M'], $inst2);
        $this->assertSame(200, $this->call('POST', "/api/sections/{$s['id']}/divers", ['diverId' => $d['id']], $inst2)[0]);
        // Pédagogie change de responsable ; retirer le responsable de la section le retire aussi comme responsable
        [, $s] = $this->call('PUT', "/api/sections/{$s['id']}", ['managerId' => $inst2Id], $this->ref);
        $this->assertSame($inst2Id, $s['manager']['id']);
        [, $s] = $this->call('DELETE', "/api/sections/{$s['id']}/instructors/{$inst2Id}", null, $this->ref);
        $this->assertNull($s['manager']);
    }

    public function testViewerIsReadOnly(): void
    {
        $viewer = $this->account('inst2@x.fr', ['ROLE_VIEWER', 'ROLE_ADMIN']); // consultation : exclusif
        [, $me] = $this->call('GET', '/api/me', null, $viewer);
        $this->assertSame([true, false, false], [$me['viewer'], $me['admin'], $me['planning']]);
        $this->assertSame(['ROLE_VIEWER'], $me['roles']);
        // lecture
        $this->assertSame(200, $this->call('GET', '/api/sections', null, $viewer)[0]);
        $this->assertSame(200, $this->call('GET', '/api/planning?from=2027-02-01T00:00:00Z&to=2027-02-08T00:00:00Z', null, $viewer)[0]);
        $this->assertSame(200, $this->call('GET', '/api/trainees', null, $viewer)[0]);
        // écriture refusée, sauf son propre profil
        [$code, $r] = $this->call('POST', '/api/trainees', ['firstName' => 'A', 'lastName' => 'B'], $viewer);
        $this->assertSame([403, 'Compte de consultation : lecture seule.'], [$code, $r['message']]);
        $this->assertSame(200, $this->call('PUT', '/api/me', ['phone' => '0612345678'], $viewer)[0]);
        // pas proposé comme encadrant ni comme DP
        $this->assertNotContains('inst2@x.fr', array_column($this->call('GET', '/api/instructors', null, $this->inst)[1], 'name'));
        [, $s] = $this->call('POST', '/api/sections', ['name' => 'X'], $this->ref);
        $this->assertSame(400, $this->call('POST', "/api/sections/{$s['id']}/instructors", ['userId' => $this->userId('inst2@x.fr')], $this->ref)[0]);
    }
}
