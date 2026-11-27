<?php

declare(strict_types=1);

namespace App\Tests\Functional\VideoGame;

use App\Model\Entity\VideoGame;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class FilterTest extends FunctionalTestCase
{
    public static function provideTagNames(): iterable
    {
        yield 'aucun tag' => [[]];
        yield 'action tag' => [['Action']];
        yield 'aventure tag' => [['Adventure']];
        yield '2 tags' => [['RPG', 'Simulation']];
        yield '3 tags' => [['RPG', 'Simulation', 'Strategy']];
    }

    public static function provideNumberTag(): iterable
    {
        yield 'aucun tag' => [0];
        yield 'un seul tag' => [1];
        yield 'deux tags' => [2];
        yield '3 tags' => [3];
    }

    /**
     * @dataProvider provideNumberTag
     */
    public function testShouldFilterVideoGamesByTags(int $tagNumber): void
    {
        $crawler = $this->get('/');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name=filter]')->form();
        $checkboxes = array_slice($form['filter[tags]'], 0, $tagNumber);
        self::assertCount(
            $tagNumber,
            $checkboxes,
            'Pas assez de tags dans le formulaire pour ce test');
        $tags = [];

        foreach ($checkboxes as $checkbox) {
            $checkbox->tick();                            // tick c'est une action du cochée la case
            $tags[] = trim($checkbox->getLabel()->textContent);
        }

        $crawler = $this->client->submit($form);
        self::assertResponseIsSuccessful();

        $videoGames = $crawler->filter('article.game-card');

        if ([] === $tags) {
            self::assertCount(
                10,
                $videoGames,
                'Pas assez de jeux vidéo affichés pour ce test');
        }

        $videoGames->each(
            static function (Crawler $videoGame) use ($tags): void {
                $gameTagNames = $videoGame->filter('.game-card-tags .tag')->each(
                    static fn (Crawler $tag): string => trim($tag->text()));

                foreach ($tags as $tag) {
                    self::assertContains(
                        $tag,
                        $gameTagNames,
                        sprintf(
                            'Un jeu vidéo affiché ne possède pas tous les tags demandés',
                            $videoGame->filter('.game-card-title')->text(),
                            $tag,
                        )
                    );
                }
            });
    }

    public function testIgnoredUnknownTags(): void
    {
        $total = count($this->getEntityManager()->getRepository(VideoGame::class)->findAll());
        $this->get('/', ['limit' => 50, 'filter' => ['tags' => [9999]]]);          // limit 50 = une seule page

        self::assertResponseIsSuccessful();
        self::assertSelectorCount($total, 'article.game-card');                        // nombre de cartes affichées = 0
    }

    public function testShouldIgnoreNonExistentTag(): void
    {
        $this->get('/', ['filter' => ['tags' => ['0']]]);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, 'article.game-card');
    }

    public function testShouldListTenVideoGames(): void
    {
        $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, 'article.game-card');
        $this->client->clickLink('2');
        self::assertResponseIsSuccessful();
    }

    public function testShouldFilterVideoGamesBySearch(): void
    {
        $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, 'article.game-card');
        $this->client->submitForm('Filtrer', ['filter[search]' => 'Jeu vidéo 49'], 'GET');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'article.game-card');
    }
}
