<?php

declare(strict_types=1);

namespace App\Tests\Functional\VideoGame;

use App\Model\Entity\Review;
use App\Model\Entity\User;
use App\Model\Entity\VideoGame;
use App\Tests\Functional\FunctionalTestCase;

final class ShowTest extends FunctionalTestCase
{
    public function provideInvalidReviewData(): iterable
    {
        yield 'note manquante' => [['comment' => 'Avis sans note']];
        yield 'note 0' => [['rating' => 0, 'comment' => 'Avis avec note 0']];
        yield 'note 6' => [['rating' => 6, 'comment' => 'Avis avec note 6']];
        yield 'commentaire manquant' => [['rating' => 5]];
        yield 'commentaire vide' => [['rating' => 5, 'comment' => '']];
        yield 'commentaire trop long' => [['rating' => 5, 'comment' => str_repeat('a', 1001)]];
    }

    public function testUserNonConnectedCannotViewForm(): void      // test pour vérifier que l'utilisateur non connecté ne peut pas voir le formulaire de review
    {
        $this->get('/jeu-video-1');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="review"]');
    }

    public function testUserCannotPostReview(): void                // test pour vérifier que l'utilisateur non connecté ne peut pas poster de review
    {
        $this->client->request('POST', '/jeu-video-1', [
            'review' => [
                'rating' => 5,
                'comment' => 'Avis anonyme',
            ],
        ]);
        self::assertResponseStatusCodeSame(401);                    // confirmation que la réponse est une erreur 401
    }

    /**
     * @dataProvider provideInvalidReviewData
     */
    public function testInvalidReviewIsRejected(array $invalidData): void                  // test pour vérifier que l'utilisateur connecté ne peut pas poster une review invalide
    {
        $em = $this->getEntityManager();
        $email = 'user+3@email.com';
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        $gameSlug = $em->getRepository(VideoGame::class)->findSlugNotReviewedByUser($user->getId())->getSlug();

        $this->login($email);                                       // connection en tant qu'utilisateur (user enregistré 0-9, sinon erreur)
        $crawler = $this->get("/{$gameSlug}");                      // aller a la page du jeu vidéo
        self::assertSelectorExists('form[name="review"]');          // confirmation que le formulaire de review est présent
        $token = $crawler->filter('input[name="review[_token]"]')->attr('value');  // récupération du token CSRF du formulaire
        $this->client->request('POST', "/{$gameSlug}", [
            'review' => $invalidData + ['_token' => $token]]);
        self::assertResponseStatusCodeSame(422);                    // confirmation que la réponse est une erreur 422 (Unprocessable Entity) car les données sont invalides

        $count = $em->getRepository(Review::class)->count([
            'user' => $user,
            'videoGame' => $em->getRepository(VideoGame::class)->findOneBy(['slug' => $gameSlug]),
        ]);                                                         // compter le nombre d'avis pour cet utilisateur et ce jeu vidéo
        self::assertSame(0, $count);                                // confirmation que le nombre d'avis est bien 0 car l'avis invalide n'a pas été enregistré
    }

    public function testShouldShowVideoGame(): void                 // test pour vérifier que la page du jeu vidéo s'affiche correctement
    {
        $this->get('/jeu-video-1');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Jeu vidéo 1');
    }

    public function testShouldAddReview(): void                     // test pour vérifier que l'utilisateur connecté peut poster une review
    {
        $this->login('user+2@email.com');                       // connection en tant qu'utilisateur
        $crawler = $this->get('/jeu-video-10');                  // aller a la page du jeu vidéo

        self::assertResponseIsSuccessful();                     // confirmation que la réponse est réussie
        self::assertSelectorExists('form[name="review"]');      // confirmation que le formulaire de review est présent

        $this->client->submitForm('Poster', [                   // soumission du formulaire avec les données de l'avis
            'review[rating]' => '5',
            'review[comment]' => 'Super jeu !',
        ]);

        self::assertResponseRedirects('/jeu-video-10');          // confirmation que la réponse est une redirection vers la page du jeu vidéo
        $this->client->followRedirect();                        // suivre la redirection

        self::assertResponseIsSuccessful();                     // confirmation que la réponse est réussie après la redirection
        self::assertSelectorNotExists('form[name="review"]');   // confirmation que le formulaire de review n'est plus présent après la soumission

        $em = $this->getEntityManager();                        // récupération de l'EntityManager
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'user+2@email.com']);                        // récupération de l'utilisateur connecté depuis bdd
        $videoGame = $em->getRepository(VideoGame::class)->findOneBy(['slug' => 'jeu-video-10']);                    // récupération du jeu vidéo depuis bdd
        $review = $em->getRepository(Review::class)->findOneBy(['user' => $user, 'videoGame' => $videoGame]);       // recuperer l'avis

        self::assertNotNull($review);                                   // confirmation que l'avis a été créé
        self::assertEquals(5, $review->getRating());                    // confirmation que la note de l'avis est correcte
        self::assertEquals('Super jeu !', $review->getComment());       // confirmation que le commentaire de l'avis est correct
    }

    public function testRedirectAfterSubmittingReview(): void       // test pour vérifier que l'utilisateur est redirigé vers la page du jeu vidéo après avoir soumis une review
    {
        $em = $this->getEntityManager();
        $email = 'user+9@email.com';
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        $gameSlug = $em->getRepository(VideoGame::class)->findSlugNotReviewedByUser($user->getId())->getSlug();
        $this->login($email);                       // connection en tant qu'utilisateur (user enregistré 0-9, sinon erreur)
        $this->get("/{$gameSlug}");                            // aller a la page du jeu vidéo

        self::assertResponseIsSuccessful();                     // confirmation que la réponse est réussie
        self::assertSelectorExists('form[name="review"]');      // confirmation que le formulaire de review est présent

        $this->client->submitForm('Poster', [                   // soumission du formulaire avec les données de l'avis
            'review[rating]' => '4',
            'review[comment]' => 'Bon jeu, mais il y a mieux !',
        ]);

        self::assertResponseStatusCodeSame(302);                    // confirmation que la réponse est une redirection(302)
        self::assertResponseRedirects("/{$gameSlug}");              // confirmation que la redirection est vers la page du jeu vidéo
    }

    public function testReviewPresent(): void                       // test pour vérifier que l'avis est bien présent dans la base de données après avoir été soumis
    {
        $em = $this->getEntityManager();                                // récupération de l'EntityManager
        $person = 'user+4@email.com';
        $user = $em->getRepository(User::class)->findOneBy([
            'email' => $person,
        ]);                                                         // récupération de l'utilisateur connecté depuis bdd
        $game = $em->getRepository(VideoGame::class)->findSlugNotReviewedByUser($user->getId())->getSlug();
        $rating = 3;
        $comment = 'Moyen, pas mal mais pas top !';

        $this->login($person);                          // connection en tant qu'utilisateur (user enregistré 0-9, sinon erreur)
        $this->get("/{$game}");                         // aller a la page du jeu vidéo

        self::assertResponseIsSuccessful();                 // confirmation que la réponse est réussie

        self::assertSelectorExists('form[name="review"]');  // confirmation que le formulaire de review est présent

        $this->client->submitForm('Poster', [                   // soumission du formulaire avec les données de l'avis
            'review[rating]' => $rating,
            'review[comment]' => $comment,
        ]);

        self::assertResponseRedirects("/{$game}");                      // confirmation que la réponse est une redirection vers la page du jeu vidéo
        $this->client->followRedirect();                                // suivre la redirection

        self::assertSelectorNotExists('form[name="review"]');           // confirmation que le formulaire de review est présent

        $review = $em->getRepository(Review::class)->findOneBy([
            'user' => $user,
            'videoGame' => $em->getRepository(VideoGame::class)->findOneBy([
                'slug' => $game]
            )]);                                                        // recuperer l'avis

        self::assertNotNull($review);                                   // confirmation que l'avis existe toujours

        self::assertSame($rating, $review->getRating());                // confirmation que la   note de l'avis est correcte

        self::assertSame($comment, $review->getComment());              // confirmation que le commentaire de l'avis est correct
    }

    public function testUserCannotReviewSameGameTwice(): void       // test pour vérifier que l'utilisateur ne peut pas poster une deuxième review pour le même jeu vidéo
    {
        $em = $this->getEntityManager();                                // récupération de l'EntityManager
        $email = 'user+2@email.com';
        $user = $em->getRepository(User::class)->findOneBy([
            'email' => $email,
        ]);                                                         // récupération de l'utilisateur connecté depuis bdd
        $gameSlug = $em->getRepository(VideoGame::class)->findSlugNotReviewedByUser($user->getId())->getSlug();
        $this->login($email);                                       // connection en tant qu'utilisateur (user enregistré 0-9, sinon erreur)
        $rating = 3;
        $comment = 'Moyen, pas mal mais pas top !';
        $newRating = 5;
        $newComment = 'Super jeu !';

        $crawler = $this->get("/{$gameSlug}");                                 // aller a la page du jeu vidéo
        self::assertSelectorExists('form[name="review"]');          // confirmation que le formulaire de review est présent
        $token = $crawler->filter('input[name="review[_token]"]')->attr('value');  // récupération du token CSRF du formulaire de review
        $this->client->submitForm('Poster', ['review' => [                       // soumission du formulaire avec les données de l'avis
            'rating' => $rating,
            'comment' => $comment,
            '_token' => $token,
        ]]);
        self::assertResponseRedirects("/{$gameSlug}");              // confirmation que la réponse est une redirection vers la page du jeu vidéo

        $this->get("/{$gameSlug}");                                 // aller a la page du jeu vidéo
        self::assertResponseIsSuccessful();                         // confirmation que la réponse est un succès
        self::assertSelectorNotExists('form[name="review"]');       // confirmation que le formulaire de review n'est plus présent

        $this->client->request('POST', "/{$gameSlug}", [
            'review' => [                                                // soumission d'une nouvelle review pour le même jeu vidéo
                'rating' => $newRating,
                'comment' => $newComment,
                '_token' => $token,
            ]]);
        self::assertResponseStatusCodeSame(403);                        // confirmation que la réponse est une erreur 403 (Forbidden) car l'utilisateur ne peut pas poster une deuxième review pour le même jeu

        $em = $this->getEntityManager();                                // récupération de l'EntityManager
        $count = $em->getRepository(Review::class)->count([
            'user' => $em->getRepository(User::class)->findOneBy([
                'email' => $email,
            ]),
            'videoGame' => $em->getRepository(VideoGame::class)->findOneBy([
                'slug' => $gameSlug,
            ]),
        ]);                                                             // compter le nombre d'avis pour cet utilisateur et ce jeu vidéo
        self::assertSame(1, $count);                                    // confirmation que le nombre d'avis est bien 1
    }
}
