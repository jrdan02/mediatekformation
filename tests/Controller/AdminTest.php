<?php

namespace App\Tests\Controller;

use App\Entity\Formation;
use App\Entity\User;
use App\Repository\CategorieRepository;
use App\Repository\FormationRepository;
use App\Repository\PlaylistRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Accès à l'administration, ajout, filtres et suppressions.
 */
class AdminTest extends WebTestCase
{
    private const NOM = 'test_admin_temporaire';
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em()->getConnection()->beginTransaction();
        $this->client->disableReboot(); // garde la même connexion, annulée à la fin du test
    }

    protected function tearDown(): void
    {
        $this->em()->getConnection()->rollBack();
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecter(array $roles): void
    {
        $user = (new User())->setUsername(self::NOM)->setPassword('inutile')->setRoles($roles);
        $this->em()->persist($user);
        $this->em()->flush();
        $this->client->loginUser($user);
    }

    public function testVisiteurRenvoyeVersLaConnexion(): void
    {
        foreach (['/admin/formation', '/admin/playlist', '/admin/categories'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseRedirects('http://localhost/login');
        }
    }

    public function testUtilisateurSimpleRefuse(): void
    {
        $this->connecter([]);
        $this->client->request('GET', '/admin/formation');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testSuppressionImpossibleParUnLien(): void
    {
        $this->connecter(['ROLE_ADMIN']);
        foreach (['/admin/formation.suppr/1', '/admin/playlist/suppr/1', '/admin/categorie/suppr/1'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(405);
        }
    }

    public function testSuppressionSansJetonIgnoree(): void
    {
        $this->connecter(['ROLE_ADMIN']);
        $formations = static::getContainer()->get(FormationRepository::class);
        $avant = $formations->count([]);
        $id = $formations->findOneBy([])->getId();
        $this->client->request('POST', '/admin/formation.suppr/' . $id);
        $this->assertSame($avant, $formations->count([]));
    }

    public function testAjoutModificationSuppressionFormation(): void
    {
        $this->connecter(['ROLE_ADMIN']);
        $formations = static::getContainer()->get(FormationRepository::class);
        $playlist = static::getContainer()->get(PlaylistRepository::class)->findOneBy([]);

        $this->client->request('GET', '/admin/formation/add');
        $this->client->submitForm('Enregistrer', [
            'formation[publishedAt]' => (new \DateTime('-1 minute'))->format('Y-m-d\TH:i'),
            'formation[title]' => 'Formation de test',
            'formation[videoId]' => 'abc123',
            'formation[playlist]' => $playlist->getId(),
        ]);
        $this->assertResponseRedirects('/admin/formation');
        $formation = $formations->findOneBy(['title' => 'Formation de test']);
        $this->assertInstanceOf(Formation::class, $formation);
        $id = $formation->getId();

        $this->client->request('GET', '/admin/formation/edit/' . $id);
        $this->client->submitForm('Enregistrer', ['formation[title]' => 'Titre modifié']);
        $this->assertSame($id, $formations->findOneBy(['title' => 'Titre modifié'])->getId());

        $page = $this->client->request('GET', '/admin/formation');
        $this->client->submit($page->filter('form[action="/admin/formation.suppr/' . $id . '"]')->form());
        $this->assertNull($formations->findOneBy(['title' => 'Titre modifié']));
    }

    public function testAjoutEtSuppressionCategorie(): void
    {
        $this->connecter(['ROLE_ADMIN']);
        $categories = static::getContainer()->get(CategorieRepository::class);
        $this->client->request('GET', '/admin/categories');
        $this->client->submitForm('Ajouter', ['nom' => 'Catégorie de test']);
        $categorie = $categories->findAllForOneName('Catégorie de test')[0];
        $id = $categorie->getId();

        $page = $this->client->request('GET', '/admin/categories');
        $this->client->submit($page->filter('form[action="/admin/categorie/suppr/' . $id . '"]')->form());
        $this->assertSame([], $categories->findAllForOneName('Catégorie de test'));
    }

    public function testFiltreParPlaylist(): void
    {
        $this->connecter(['ROLE_ADMIN']);
        $page = $this->client->request('GET', '/admin/formation');
        $form = $page->filter('form[action="/admin/formation/index/recherche/name/playlist"]')->form(['recherche' => 'Eclipse']);
        $this->client->submit($form);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('tbody tr td:nth-child(2)', 'Eclipse');
    }
}
