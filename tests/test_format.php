<?php

/**
 * Tests de la classe Format (affichage des nombres, unités et dates en français).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_format.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Format;

$nbsp = Format::ESPACE;

section('Nombres');
verifierEgal('12.5 avec 1 décimale → 12,5', '12,5', Format::nombre(12.5, 1));
verifierEgal('12 avec 1 décimale → 12,0', '12,0', Format::nombre(12.0, 1));
verifierEgal('arrondi 12.46 → 12,5', '12,5', Format::nombre(12.46, 1));
verifierEgal('milliers : 1250.5 → 1 250,5', "1{$nbsp}250,5", Format::nombre(1250.5, 1));
verifierEgal('0 décimale : 245.4 → 245', '245', Format::nombre(245.4, 0));
verifierEgal('null → —', '—', Format::nombre(null));
verifierEgal('pas de « -0,0 » pour -0.01', '0,0', Format::nombre(-0.01, 1));
verifierEgal('négatif conservé : -2.5 → -2,5', '-2,5', Format::nombre(-2.5, 1));

section('Valeurs nutritionnelles avec unité');
verifierEgal('kcal sans décimale : 245.6 → 246 kcal', "246{$nbsp}kcal", Format::valeur(245.6, 'kcal'));
verifierEgal('grammes à 0,1 : 12.54 → 12,5 g', "12,5{$nbsp}g", Format::valeur(12.54, 'g'));
verifierEgal('mg à 0,1 : 3.25 → 3,3 mg', "3,3{$nbsp}mg", Format::valeur(3.25, 'mg'));
verifierEgal('µg à 0,1 : 1.1 → 1,1 µg', "1,1{$nbsp}µg", Format::valeur(1.1, 'µg'));
verifierEgal('0 reste 0 (pas « — ») : 0 g → 0,0 g', "0,0{$nbsp}g", Format::valeur(0.0, 'g'));
verifierEgal('inconnue → —', '—', Format::valeur(null, 'g'));
verifier('HTML d\'une valeur inconnue : info-bulle « Donnée non disponible »',
    str_contains(Format::valeurHtml(null, 'g'), 'title="Donnée non disponible"'));

section('Quantités d\'ingrédients');
verifierEgal('quantité entière sans décimale : 200 g', "200{$nbsp}g", Format::quantite(200.0, 'g'));
verifierEgal('quantité décimale : 12,5 ml', "12,5{$nbsp}ml", Format::quantite(12.5, 'ml'));
verifierEgal('milliers : 1 000 g', "1{$nbsp}000{$nbsp}g", Format::quantite(1000.0, 'g'));

section('Dates');
verifierEgal('date courte', '07/12/2026', Format::date('2026-12-07'));
verifierEgal('date vide → —', '—', Format::date(''));
verifierEgal('date invalide → —', '—', Format::date('2026-02-31'));
verifierEgal('date avec jour (lundi)', 'Lundi 07/12/2026', Format::dateAvecJour('2026-12-07'));
verifierEgal('date avec jour (dimanche)', 'Dimanche 13/12/2026', Format::dateAvecJour('2026-12-13'));
verifierEgal('date longue', 'vendredi 20 novembre 2026', Format::dateLongue('2026-11-20'));
verifierEgal('date longue (accent : février)', 'lundi 1 février 2027', Format::dateLongue('2027-02-01'));
verifierEgal('date et heure', '20/11/2026 à 14h05', Format::dateHeure('2026-11-20 14:05:00'));
verifierEgal('objet DateTime accepté', '01/01/2027', Format::date(new DateTimeImmutable('2027-01-01')));

section('Âge');
$reference = new DateTimeImmutable('2026-11-20');
verifierEgal('anniversaire demain → 25 ans', 25, Format::age('2000-11-21', $reference));
verifierEgal('anniversaire aujourd\'hui → 26 ans', 26, Format::age('2000-11-20', $reference));
verifierEgal('né un 29 février', 18, Format::age('2008-02-29', $reference));
verifierException('date de naissance invalide refusée', InvalidArgumentException::class, fn () => Format::age('abc'));

section('Majuscule');
verifierEgal('première lettre accentuée', 'Été', Format::majuscule('été'));

section('Portions et pourcentages (phase 6)');
verifierEgal('1 → « 1 portion »', '1 portion', Format::portions(1.0));
verifierEgal('0,5 → « 0,5 portion »', '0,5 portion', Format::portions(0.5));
verifierEgal('1,5 → « 1,5 portion » (singulier sous 2)', '1,5 portion', Format::portions(1.5));
verifierEgal('2 → « 2 portions »', '2 portions', Format::portions(2.0));
verifierEgal('0,7 → « 70 % » (espace insécable)', '70' . "\u{00A0}" . '%', Format::pourcentage(0.7));
verifierEgal('5,5 ÷ 7 → « 79 % » (arrondi à l\'affichage)', '79' . "\u{00A0}" . '%', Format::pourcentage(5.5 / 7));
verifierEgal('0 → « 0 % »', '0' . "\u{00A0}" . '%', Format::pourcentage(0.0));

section('Salutation selon l\'heure (phase 8E)');
$a = fn (string $heure) => Format::salutation(new DateTimeImmutable('2026-11-26 ' . $heure));
verifierEgal('4 h 59 → Bonsoir (nuit)', 'Bonsoir', $a('04:59'));
verifierEgal('5 h 00 → Bonjour', 'Bonjour', $a('05:00'));
verifierEgal('11 h 59 → Bonjour', 'Bonjour', $a('11:59'));
verifierEgal('12 h 00 → Bon après-midi', 'Bon après-midi', $a('12:00'));
verifierEgal('17 h 59 → Bon après-midi', 'Bon après-midi', $a('17:59'));
verifierEgal('18 h 00 → Bonsoir', 'Bonsoir', $a('18:00'));
verifierEgal('minuit → Bonsoir', 'Bonsoir', $a('00:00'));

resume();
