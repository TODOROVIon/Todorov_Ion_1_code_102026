<?php

declare(strict_types=1);

namespace App\Tests\Functional\VideoGame;

use App\Model\Entity\Tag;
use App\Model\Entity\VideoGame;
use App\Tests\Functional\FunctionalTestCase;

final class FilterTest extends FunctionalTestCase
{
    public static function provideTagNames(): iterable
    {
        yield 'aucun tag'=>[[]];
        yield 'action tag'=>[['Action']];
        yield 'aventure tag'=>[['Adventure']];
        yield '2 tags'=>[['RPG', 'Simulation']];
        yield '3 tags'=>[['RPG', 'Simulation','Strategy']];
    }

    /**
     * @dataProvider provideTagNames
     */
    public function testShouldFilterVideoGamesByTags(array $tagNames): void
    {
        $em=$this->getEntityManager();

        $tagIds =[];                                                                // noms de tags -> ids
        foreach ($tagNames as $name) {
            $tagIds[] = $em->getRepository(Tag::class)->findOneBy(['name'=>$name])->getId();
        }

        $expected = count(array_filter(                                             // attendu calculé en PHP
            $em->getRepository(VideoGame::class)->findAll(),
            function (VideoGame $game) use ($tagNames):bool {
                $gameTagNames = $game->getTags()->map(fn (Tag $tag): string => $tag->getName())->toArray();
                return []=== array_diff($tagNames, $gameTagNames);                  //le jeu possède tous les tags demandés
            }
        ));

        $this->get('/', ['limit' => 50,'filter' => ['tags' => $tagIds]]);          //limit 50 = une seule page

        self::assertResponseIsSuccessful();
        self::assertSelectorCount($expected, 'article.game-card');                  // nombre de cartes affichées = attendu
    }

    public function testIgnoredUnknownTags():void
    {
        $total = count( $this->getEntityManager()->getRepository(VideoGame::class)->findAll());
        $this->get('/', ['limit' => 50,'filter' => ['tags' => [9999]]]);          //limit 50 = une seule page

        self::assertResponseIsSuccessful();
        self::assertSelectorCount($total, 'article.game-card');                        // nombre de cartes affichées = 0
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
