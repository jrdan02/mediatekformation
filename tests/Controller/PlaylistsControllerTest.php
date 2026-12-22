<?php 

namespace App\Tests\Controller;

use App\Repository\PlaylistRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class PlaylistsControllerTest extends WebTestCase{
    
    /**
     * testFiltrePlaylist
     * flitre de playslist 
     * @return void
     */
    public function testFiltrePlaylist(){

          $client = static::createClient();
        $client->request('GET', '/playlists');
        $this->assertResponseIsSuccessful();

        $page = $client->submitForm('filtrer', [
            'recherche' =>'Eclipse et Java'
        ]);
        $this->assertSelectorTextContains('h5', 'Eclipse et Java');
    }
    
        
    /**
     * testTriPlaylist
     * tri de playlist retirn h5
     * @return void
     */
    public function testTriPlaylist(){
        $client = static::createClient();
        $client->request('GET', '/playlists/tri/name/ASC');
        $premiere = static::getContainer()->get(PlaylistRepository::class)->findAllOrderByName('ASC')[0];
        $this->assertSelectorTextContains('h5', $premiere->getName());

    }
    
    /**
     * testclikPlaylist
     * verification lien de playlists
     * @return void
     */
    public function testclikPlaylist(){
        $client = static::createClient(); 
        $client->request('GET', '/playlists');
        $client->clickLink('Voir détail');
        
        $resp = $client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $resp->getStatusCode());

        $premiere = static::getContainer()->get(PlaylistRepository::class)->findAllOrderByName('ASC')[0];
        $url = $client->getRequest()->server->get("REQUEST_URI");
        $this->assertEquals('/playlists/playlist/' . $premiere->getId(), $url);
        
        $this->assertSelectorTextContains('h4', $premiere->getName());
    }

    /**
     * Tri par nombre de formations : la page plantait (erreur 500).
     */
    public function testTriNbFormations(): void
    {
        $client = static::createClient();
        foreach (['ASC', 'DESC'] as $ordre) {
            $page = $client->request('GET', '/playlists/tri/nbformations/' . $ordre);
            $this->assertResponseIsSuccessful();
            $nombres = $page->filter('tbody tr td:nth-child(3)')->each(fn ($td) => (int) trim($td->text()));
            $attendu = $nombres;
            $ordre === 'ASC' ? sort($attendu) : rsort($attendu);
            $this->assertSame($attendu, $nombres);
        }
    }

    public function testPlaylistInconnue(): void
    {
        $client = static::createClient();
        $client->request('GET', '/playlists/playlist/999999');
        $this->assertResponseStatusCodeSame(404);
    }
}
