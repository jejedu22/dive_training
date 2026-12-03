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
        $em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->setLevel('E1')->setDp(true);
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
        $this->assertSame(400, $this->call('PUT', $url, ['userId' => $inst2Id], $this->ref)[0], 'sans case DP ni niveau');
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
        $em->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr'])->setLevel('E3')->setDp(true);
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

    public function testEquitableDistribution(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $ids = [];
        foreach (['inst@x.fr' => 'E1', 'inst2@x.fr' => 'E2', 'ref@x.fr' => 'E3'] as $email => $lvl) {
            $u = $em->getRepository(User::class)->findOneBy(['email' => $email])->setLevel($lvl)->setDp(true);
            $ids[$email] = $u->getId();
        }
        $em->flush();
        // 2027-02-01 → 2027-02-28 : lundis et mercredis = 8 dates ; une inscription manuelle de ref le 3
        $this->call('PUT', "/api/slots/{$this->slot}/dates/2027-02-03/director", ['userId' => $ids['ref@x.fr']], $this->ref);
        $body = ['from' => '2027-02-01', 'to' => '2027-02-28', 'mode' => 'fill'];
        $this->assertSame(403, $this->call('POST', '/api/directors/auto', $body, $this->inst)[0], 'référents seulement');

        // aperçu : 7 dates à pourvoir, 8 au total réparties 3/3/2 (ref en a déjà une)
        [$code, $r] = $this->call('POST', '/api/directors/auto', $body + ['dryRun' => true], $this->ref);
        $this->assertSame(200, $code);
        $this->assertCount(7, $r['assignments']);
        $counts = array_column($r['counts'], 'count', 'name');
        $this->assertEqualsCanonicalizing([3, 3, 2], array_values($counts));
        $this->assertNull($this->dpOf('2027-02-01'), 'aperçu : rien enregistré');
        // pas deux fois de suite le même encadrant
        $seq = array_column($r['assignments'], 'name');
        for ($i = 1; $i < count($seq); $i++) $this->assertNotSame($seq[$i - 1], $seq[$i]);

        // enregistrement, puis liste par date
        $this->call('POST', '/api/directors/auto', $body + ['dryRun' => false], $this->ref);
        [, $l] = $this->call('GET', '/api/directors?from=2027-02-01&to=2027-02-28', null, $this->inst);
        $this->assertCount(8, $l['dates']);
        $this->assertSame(0, count(array_filter($l['dates'], fn ($d) => $d['director'] === null)));
        $this->assertFalse($l['dates'][1]['director']['auto'], 'inscription manuelle conservée');
        $this->assertTrue($l['dates'][0]['director']['auto']);
        $this->assertEqualsCanonicalizing([3, 3, 2], array_column($l['counts'], 'count'));

        // nouvelle répartition sur deux encadrants seulement : les affectations automatiques sont refaites, la manuelle reste
        [, $r] = $this->call('POST', '/api/directors/auto', ['from' => '2027-02-01', 'to' => '2027-02-28', 'mode' => 'redistribute', 'userIds' => [$ids['inst@x.fr'], $ids['inst2@x.fr']], 'dryRun' => false], $this->ref);
        $this->assertCount(7, $r['assignments']);
        [, $l] = $this->call('GET', '/api/directors?from=2027-02-01&to=2027-02-28', null, $this->inst);
        $c = array_column($l['counts'], 'count', 'name');
        $this->assertSame([4, 3, 1], [max($c['inst@x.fr'], $c['inst2@x.fr']), min($c['inst@x.fr'], $c['inst2@x.fr']), $c['ref@x.fr']]);
        $this->assertSame('ref@x.fr', $l['dates'][1]['director']['name']);
        $this->assertSame(400, $this->call('POST', '/api/directors/auto', ['from' => '2027-02-01', 'to' => '2028-06-01'], $this->ref)[0], '400 jours au plus');
    }

    public function testSlotWithoutDirector(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(User::class)->findOneBy(['email' => 'inst2@x.fr'])->setLevel('E2')->setDp(true);
        $em->flush();
        // créneau d'apnée le lundi soir : pas de DP
        $apnea = $this->call('POST', '/api/slots', ['label' => 'Apnée', 'weekdays' => [1], 'startTime' => '18:00', 'endTime' => '19:00', 'needsDirector' => false], $this->ref)[1];
        $this->assertFalse($apnea['needsDirector']);
        $slots = array_column($this->call('GET', '/api/slots', null, $this->ref)[1], 'needsDirector', 'id');
        $this->assertTrue($slots[$this->slot], 'par défaut : DP requis');

        $day = $this->planningOf('2027-02-08');
        $this->assertSame('Apnée', $day[0]['label']);
        $this->assertArrayNotHasKey('director', $day[0], 'pas de DP à pourvoir');
        $this->assertArrayHasKey('director', $day[1]);
        $instId = $em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->getId();
        $this->assertSame(400, $this->call('PUT', "/api/slots/{$apnea['id']}/dates/2027-02-08/director", ['userId' => $instId], $this->ref)[0]);

        // planning des DP et répartition : seulement l'entraînement (lundis et mercredis de février = 8 dates)
        [, $l] = $this->call('GET', '/api/directors?from=2027-02-01&to=2027-02-28', null, $this->inst);
        $this->assertCount(8, $l['dates']);
        [, $r] = $this->call('POST', '/api/directors/auto', ['from' => '2027-02-01', 'to' => '2027-02-28', 'dryRun' => true], $this->ref);
        $this->assertCount(8, $r['assignments']);
        $this->assertSame([4, 4], array_column($r['counts'], 'count'));

        // l'entraînement passe sans DP : plus rien à répartir
        $this->call('PUT', "/api/slots/{$this->slot}", ['needsDirector' => false], $this->ref);
        $this->assertCount(0, $this->call('GET', '/api/directors?from=2027-02-01&to=2027-02-28', null, $this->inst)[1]['dates']);
    }
}
