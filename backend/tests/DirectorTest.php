<?php
namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Directeur de plongée (DP) des dates d'activité. */
class DirectorTest extends ApiTestCase
{
    private int $slot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->call('POST', '/api/pools', ['name' => 'Fosse', 'lanes' => [['name' => 'L1']]], $this->ref);
        $this->slot = $this->call('POST', '/api/slots', ['label' => 'Entraînement', 'weekdays' => [1, 3], 'startTime' => '20:00', 'endTime' => '22:00'], $this->ref)[1]['id'];
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->setLevel('E1');
        $em->flush();
    }

    private function dpOf(string $day, ?string $token = null): ?array
    {
        return $this->planningOf($day, $token ?? $this->inst)[0]['director'];
    }

    public function testReferentAssignsDirector(): void
    {
        $instId = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->getId();
        $inst2Id = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'inst2@x.fr'])->getId();
        $url = "/api/slots/{$this->slot}/dates/2027-02-08/director";

        // encadrants E1 et plus seulement ; inscription par un référent
        [, $el] = $this->call('GET', '/api/directors/eligible', null, $this->ref);
        $this->assertSame(['inst@x.fr'], array_column($el, 'name'));
        $this->assertSame(403, $this->call('PUT', $url, ['userId' => $instId], $this->inst)[0], 'référents seulement');
        $this->assertSame(400, $this->call('PUT', $url, ['userId' => $inst2Id], $this->ref)[0], 'sans niveau');
        $this->assertSame(400, $this->call('PUT', "/api/slots/{$this->slot}/dates/2027-02-09/director", ['userId' => $instId], $this->ref)[0], 'pas de créneau le mardi');

        $this->assertNull($this->dpOf('2027-02-08'));
        [$code, $r] = $this->call('PUT', $url, ['userId' => $instId, 'note' => 'Ouverture 19h45'], $this->ref);
        $this->assertSame(200, $code);
        $this->assertSame(['inst@x.fr', 'E1', 'Ouverture 19h45', 'ref@x.fr'], [$r['director']['name'], $r['director']['level'], $r['director']['note'], $r['director']['assignedBy']]);
        $this->assertSame('inst@x.fr', $this->dpOf('2027-02-08')['name']);
        $this->assertNull($this->dpOf('2027-02-10'), 'un DP par date');
        $this->assertArrayNotHasKey('phone', $this->dpOf('2027-02-08'));

        // répétition : tous les lundis sans DP jusqu'au 1er mars (le 15 a déjà un DP, il est conservé)
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr'])->setLevel('E3');
        $em->flush();
        $refId = $em->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr'])->getId();
        $this->call('PUT', "/api/slots/{$this->slot}/dates/2027-02-15/director", ['userId' => $refId], $this->ref);
        [, $r] = $this->call('PUT', $url, ['userId' => $instId, 'repeatUntil' => '2027-03-01'], $this->ref);
        $this->assertSame(2, $r['repeated'], '22 février et 1er mars');
        $this->assertSame('ref@x.fr', $this->dpOf('2027-02-15')['name']);
        $this->assertSame('inst@x.fr', $this->dpOf('2027-03-01')['name']);
        $this->assertNull($this->dpOf('2027-02-17'), 'mercredis non concernés');

        // retrait
        $this->call('PUT', $url, ['userId' => null], $this->ref);
        $this->assertNull($this->dpOf('2027-02-08'));

        // lien de partage : nom seulement
        [, $link] = $this->call('POST', '/api/share-links', [], $this->ref);
        [, $p] = $this->call('GET', "/api/public/{$link['token']}/planning?from=2027-02-15T00:00:00%2B01:00&to=2027-02-16T00:00:00%2B01:00");
        $this->assertSame(['name' => 'ref@x.fr'], $p['occurrences'][0]['director']);
    }
}
