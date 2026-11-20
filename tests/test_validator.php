<?php

/**
 * Tests de la classe Validator (validation des formulaires).
 * La règle unique() utilise la base « nutrition » (lecture seule).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_validator.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Validator;

/** Valide un seul champ avec une règle et renvoie son message d'erreur (ou null). */
function erreur(array $donnees, callable $regles, string $champ = 'x'): ?string
{
    $v = new Validator($donnees);
    $regles($v);
    return $v->getErreurs()[$champ] ?? null;
}

section('Nombres avec virgule ou point');
verifierEgal('« 12,5 » → 12.5', 12.5, Validator::normaliserNombre('12,5'));
verifierEgal('« 12.5 » → 12.5', 12.5, Validator::normaliserNombre('12.5'));
verifierEgal('« 12 » → 12.0', 12.0, Validator::normaliserNombre('12'));
verifierEgal('espaces autour acceptés', 3.1, Validator::normaliserNombre(' 3,10 '));
verifierEgal('« abc » refusé', null, Validator::normaliserNombre('abc'));
verifierEgal('« 1,2,3 » refusé', null, Validator::normaliserNombre('1,2,3'));
verifierEgal('« 12, » refusé', null, Validator::normaliserNombre('12,'));
verifier('règle nombre : « 12,5 » valide', erreur(['x' => '12,5'], fn ($v) => $v->nombre('x')) === null);
verifier('règle nombre : « douze » invalide', erreur(['x' => 'douze'], fn ($v) => $v->nombre('x')) !== null);
verifier('règle nombre : champ vide accepté (facultatif)', erreur(['x' => ''], fn ($v) => $v->nombre('x')) === null);

section('Intervalles');
verifier('0,5 dans [0,5 ; 5]', erreur(['x' => '0,5'], fn ($v) => $v->entre('x', 0.5, 5)) === null);
verifier('5 dans [0,5 ; 5] (borne incluse)', erreur(['x' => '5'], fn ($v) => $v->entre('x', 0.5, 5)) === null);
verifier('5,5 hors de [0,5 ; 5]', erreur(['x' => '5,5'], fn ($v) => $v->entre('x', 0.5, 5)) !== null);
verifierEgal('message en français avec virgule', 'La valeur doit être comprise entre 0,5 et 5.',
    erreur(['x' => '9'], fn ($v) => $v->entre('x', 0.5, 5)));

section('Champs obligatoires et longueurs');
verifierEgal('vide → message', 'Le nom est obligatoire.', erreur(['x' => '  '], fn ($v) => $v->obligatoire('x', 'Le nom')));
verifier('champ absent → message', erreur([], fn ($v) => $v->obligatoire('x', 'Le nom')) !== null);
verifier('« 0 » est une valeur remplie', erreur(['x' => '0'], fn ($v) => $v->obligatoire('x', 'Le nom')) === null);
verifier('longueur max dépassée', erreur(['x' => str_repeat('é', 101)], fn ($v) => $v->longueurMax('x', 100)) !== null);
verifier('longueur max : 100 caractères accentués acceptés', erreur(['x' => str_repeat('é', 100)], fn ($v) => $v->longueurMax('x', 100)) === null);
verifier('longueur min', erreur(['x' => 'ab'], fn ($v) => $v->longueurMin('x', 3)) !== null);

section('E-mails');
verifier('e-mail valide', erreur(['x' => 'k.haddad@nutrition.dz'], fn ($v) => $v->email('x')) === null);
verifier('e-mail sans @ refusé', erreur(['x' => 'k.haddad.nutrition.dz'], fn ($v) => $v->email('x')) !== null);
verifier('e-mail sans domaine refusé', erreur(['x' => 'karim@'], fn ($v) => $v->email('x')) !== null);

section('Dates');
verifier('date valide', erreur(['x' => '2026-12-07'], fn ($v) => $v->date('x')) === null);
verifier('31 février refusé', erreur(['x' => '2026-02-31'], fn ($v) => $v->date('x')) !== null);
verifier('format jj/mm/aaaa refusé (le champ date envoie AAAA-MM-JJ)', erreur(['x' => '07/12/2026'], fn ($v) => $v->date('x')) !== null);
$ordre = fn ($v) => $v->dateApres('debut', 'fin', 'La date de fin doit être postérieure ou égale à la date de début.');
verifier('fin = début accepté', erreur(['debut' => '2026-12-07', 'fin' => '2026-12-07'], $ordre, 'fin') === null);
verifier('fin avant début refusé (sur le champ fin)', erreur(['debut' => '2026-12-07', 'fin' => '2026-12-06'], $ordre, 'fin') !== null);

section('Listes, téléphone, mot de passe');
verifier('valeur de la liste', erreur(['x' => 'femme'], fn ($v) => $v->dansListe('x', ['homme', 'femme'])) === null);
verifier('valeur hors liste', erreur(['x' => 'autre'], fn ($v) => $v->dansListe('x', ['homme', 'femme'])) !== null);
verifier('téléphone 0550 12 34 56', erreur(['x' => '0550 12 34 56'], fn ($v) => $v->telephone('x')) === null);
verifier('téléphone +213 550 12 34 56', erreur(['x' => '+213 550 12 34 56'], fn ($v) => $v->telephone('x')) === null);
verifier('téléphone avec lettres refusé', erreur(['x' => '0550 AB 34 56'], fn ($v) => $v->telephone('x')) !== null);
verifier('téléphone trop court refusé', erreur(['x' => '0550'], fn ($v) => $v->telephone('x')) !== null);
verifier('mot de passe Demo@2026 accepté', erreur(['x' => 'Demo@2026'], fn ($v) => $v->motDePasse('x')) === null);
verifier('mot de passe sans chiffre refusé', erreur(['x' => 'motdepasse'], fn ($v) => $v->motDePasse('x')) !== null);
verifier('mot de passe sans lettre refusé', erreur(['x' => '12345678'], fn ($v) => $v->motDePasse('x')) !== null);
verifier('mot de passe de 7 caractères refusé', erreur(['x' => 'abc1234'], fn ($v) => $v->motDePasse('x')) !== null);
verifier('confirmation différente refusée',
    erreur(['a' => 'Demo@2026', 'b' => 'Demo@2027'], fn ($v) => $v->identique('a', 'b', 'Différents.'), 'b') !== null);

section('Unicité en base (comptes de démonstration)');
$unique = fn ($v) => $v->unique('x', 'utilisateur', 'email', 'Déjà utilisé.');
verifier('e-mail existant refusé', erreur(['x' => 'chef@nutrition.dz'], $unique) !== null);
verifier('e-mail existant en majuscules refusé (collation insensible)', erreur(['x' => 'CHEF@nutrition.dz'], $unique) !== null);
verifier('e-mail libre accepté', erreur(['x' => 'personne@exemple.dz'], $unique) === null);
$chefId = (int) App\Core\Database::getConnexion()->query("SELECT id FROM utilisateur WHERE email = 'chef@nutrition.dz'")->fetchColumn();
verifier('son propre e-mail accepté en modification',
    erreur(['x' => 'chef@nutrition.dz'], fn ($v) => $v->unique('x', 'utilisateur', 'email', 'Déjà utilisé.', $chefId)) === null);
verifierException('table hors liste blanche refusée', InvalidArgumentException::class,
    fn () => (new Validator(['x' => 'a']))->unique('x', 'utilisateur', 'mot_de_passe', '…'));

section('Un seul message par champ');
$v = (new Validator(['x' => '']))->obligatoire('x', 'Le champ')->obligatoire('x', 'Encore');
verifierEgal('le premier message est gardé', ['x' => 'Le champ est obligatoire.'], $v->getErreurs());

resume();
