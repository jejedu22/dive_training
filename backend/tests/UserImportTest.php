<?php
namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Import de comptes encadrants depuis un tableur. */
class UserImportTest extends ApiTestCase
{
    public function testImport(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(User::class)->findOneBy(['email' => 'ref@x.fr'])->setRoles(['ROLE_ADMIN']);
        $em->flush();
        $admin = $this->login('ref@x.fr');
        $this->call('POST', '/api/sections', ['name' => 'Niveau 1'], $admin);

        $rows = [
            ['line' => 2, 'email' => ' Claire@Club.fr ', 'name' => 'Claire Dubois', 'phone' => '612345678', 'level' => 'MF2', 'role' => 'Référent', 'tsi' => 'oui', 'sections' => 'niveau 1; Inconnue'],
            ['line' => 3, 'email' => 'marc@club.fr', 'name' => 'Marc Leroy', 'level' => 'e1'],
            ['line' => 4, 'email' => 'inst@x.fr', 'name' => 'Nouveau nom', 'level' => 'E2'],
            ['line' => 5, 'email' => 'pas-un-email', 'name' => 'X'],
            ['line' => 6, 'email' => 'marc@club.fr', 'name' => 'Doublon'],
            ['line' => 7, 'email' => 'zoe@club.fr', 'name' => 'Zoé', 'level' => 'E9'],
        ];
        $this->assertSame(403, $this->call('POST', '/api/users/import', ['rows' => $rows], $this->inst)[0], 'administrateurs seulement');

        // vérification : rien n'est enregistré
        [$code, $r] = $this->call('POST', '/api/users/import', ['rows' => $rows, 'dryRun' => true], $admin);
        $this->assertSame(200, $code);
        $this->assertSame(['create', 'create', 'skip', 'error', 'error', 'error'], array_column($r['results'], 'action'));
        $this->assertSame([2, 0, 1, 3], [$r['created'], $r['updated'], $r['skipped'], $r['errors']]);
        $this->assertSame('claire@club.fr', $r['results'][0]['email']);
        $this->assertSame(['Section inconnue ignorée : Inconnue'], $r['results'][0]['messages']);
        $this->assertStringContainsString('ligne 3', $r['results'][4]['messages'][0]);
        $this->assertStringContainsString('Niveau inconnu', $r['results'][5]['messages'][0]);
        $this->assertNull($r['results'][0]['password']);
        $this->assertNull($em->getRepository(User::class)->findOneBy(['email' => 'claire@club.fr']));

        // import réel avec mise à jour des comptes existants
        [, $r] = $this->call('POST', '/api/users/import', ['rows' => $rows, 'dryRun' => false, 'update' => true], $admin);
        $this->assertSame([2, 1, 0, 3], [$r['created'], $r['updated'], $r['skipped'], $r['errors']]);
        $pwd = $r['results'][0]['password'];
        $this->assertMatchesRegularExpression('/^[A-Za-z2-9]{12}$/', $pwd);
        $em->clear();
        $claire = $em->getRepository(User::class)->findOneBy(['email' => 'claire@club.fr']);
        $this->assertSame(['Claire Dubois', '0612345678', 'E4', true, true], [$claire->getName(), $claire->getPhone(), $claire->getLevel(), $claire->isTsi(), $claire->canPlan() && $claire->canTeach()]);
        $this->assertSame(['Nouveau nom', 'E2'], [$em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->getName(), $em->getRepository(User::class)->findOneBy(['email' => 'inst@x.fr'])->getLevel()]);
        // la personne peut se connecter avec le mot de passe provisoire ; elle encadre la section
        $this->assertSame(200, $this->call('POST', '/api/login_check', ['email' => 'claire@club.fr', 'password' => $pwd])[0]);
        [, $sections] = $this->call('GET', '/api/sections', null, $admin);
        $this->assertContains('claire@club.fr', array_column($sections[0]['instructors'], 'email'));

        $this->assertSame(400, $this->call('POST', '/api/users/import', ['rows' => array_fill(0, 51, ['email' => 'a@b.fr', 'name' => 'A'])], $admin)[0]);
    }
}
