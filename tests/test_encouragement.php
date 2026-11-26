<?php

/**
 * Tests de la phase 8E (sans base de données) : message positif du jour (Encouragement)
 * et repas « fait » (SuiviRepas::estFait(), qui décide d'une journée complète).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_encouragement.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Models\Encouragement;
use App\Models\SuiviRepas;

section('Liste des messages');
verifierEgal('20 messages', 20, count(Encouragement::MESSAGES));
verifierEgal('tous différents', 20, count(array_unique(Encouragement::MESSAGES)));
$interdits = ['poids', 'kilo', 'calorie', 'kcal', 'régime', 'maigr', 'grossi', 'mince', 'interdit', 'faute'];
$fautifs = array_filter(Encouragement::MESSAGES, function (string $m) use ($interdits): bool {
    foreach ($interdits as $mot) {
        if (str_contains(mb_strtolower($m), $mot)) {
            return true;
        }
    }
    return false;
});
verifier('aucun message ne parle de poids, de calories ni de régime', $fautifs === [], implode(' | ', $fautifs));
$tropLongs = array_filter(Encouragement::MESSAGES, fn (string $m) => mb_strlen($m) > 110);
verifier('messages courts (110 caractères au plus)', $tropLongs === [], implode(' | ', $tropLongs));

section('Message du jour');
verifierEgal('même date → même message', Encouragement::duJour('2026-11-26'), Encouragement::duJour('2026-11-26'));
verifier('le lendemain → un autre message', Encouragement::duJour('2026-11-26') !== Encouragement::duJour('2026-11-27'));
verifierEgal('la liste recommence 20 jours plus tard', Encouragement::duJour('2026-11-26'), Encouragement::duJour('2026-12-16'));
$vus = [];
for ($i = 0; $i < 20; $i++) {
    $vus[] = Encouragement::duJour((new DateTimeImmutable('2027-01-01'))->modify("+$i days")->format('Y-m-d'));
}
verifierEgal('20 jours de suite → les 20 messages', 20, count(array_unique($vus)));
verifierEgal('1er janvier 1970 → premier message', Encouragement::MESSAGES[0], Encouragement::duJour('1970-01-01'));
verifier('changement d\'année (31/12 → 01/01) : un autre message',
    Encouragement::duJour('2026-12-31') !== Encouragement::duJour('2027-01-01'));

section('Repas « fait » (journée complète)');
verifier('Réalisé → fait', (new SuiviRepas(1, SuiviRepas::STATUT_REALISE))->estFait());
verifier('Partiellement → fait', (new SuiviRepas(1, SuiviRepas::STATUT_PARTIEL))->estFait());
verifier('Non réalisé → renseigné mais pas fait', !(new SuiviRepas(1, SuiviRepas::STATUT_NON_REALISE))->estFait());

resume();
