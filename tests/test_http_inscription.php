<?php

/**
 * Tests HTTP de la phase 8B : page d'accueil publique et inscription en ligne (WAMP démarré).
 *
 * - accueil : 200 pour un visiteur, sections, équipe = nutritionnistes ACTIFS seulement, jamais
 *   l'e-mail ni le téléphone de l'équipe, aucune ressource externe ; utilisateur connecté redirigé ;
 * - inscription : 405 / jeton CSRF, trop rapide, champ piège, RG21, consentement, e-mail unique,
 *   saisie conservée (jamais le mot de passe), limite de 3 par heure et par adresse (RG23) ;
 * - après l'inscription : connexion automatique, page d'attente, accès limité (Aujourd'hui, programme,
 *   historique, suivi, nouvelle demande → redirigés ou 403), « Mes demandes » et « Mon compte » ;
 * - chef : badge « Inscription », filtre « En attente d'affectation », dossier, validation (le patient
 *   voit alors « Aujourd'hui » avec l'état vide), refus (réponse obligatoire, page d'attente) ;
 * - un nutritionniste ne voit jamais un patient sans nutritionniste (403, absent des listes) ;
 * - XSS dans le nom et le motif.
 *
 * Les comptes de test (@http-inscription.test) sont supprimés au début et à la fin.
 * Prérequis : installer.php --demo. Le test attend 3 secondes (RG23 : envoi trop rapide).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_inscription.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Demande;
use App\Models\Inscription;
use App\Models\NutritionnisteChef;
use App\Models\Utilisateur;

$db = Database::getConnexion();

const DOMAINE = '@http-inscription.test';
const XSS = '<script>alert("xss")</script>';

function nettoyer(PDO $db): void
{
    $patients = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%" . DOMAINE . "' AND role = 'patient') AS t";
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($patients)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($patients)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($patients)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($patients)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($patients)");
    $equipe = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%" . DOMAINE . "') AS t";
    $db->exec("DELETE FROM nutritionniste WHERE utilisateur_id IN ($equipe)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($equipe)");
}

/** Données valides du formulaire (le jeton CSRF est ajouté au moment de l'envoi). */
function formulaire(string $prenom, array $remplacements = []): array
{
    return $remplacements + [
        'prenom' => $prenom, 'nom' => 'Http', 'sexe' => 'femme', 'date_naissance' => '1990-04-15',
        'telephone' => '0552 11 22 33', 'email' => strtolower($prenom) . DOMAINE,
        'mot_de_passe' => 'Secret123', 'mot_de_passe_confirmation' => 'Secret123',
        'nutritionniste_souhaite_id' => '', 'motif' => '', 'consentement' => '1', 'site_web' => '',
    ];
}

/** Envoie le formulaire avec le jeton de la page déjà affichée par ce navigateur. */
function envoyer(Navigateur $n, string $jeton, array $donnees): array
{
    return $n->requete('POST', 'inscription/enregistrer', ['csrf_jeton' => $jeton] + $donnees);
}

/** Jeton CSRF d'une page déjà reçue. */
function jetonDe(array $page): string
{
    preg_match('/name="csrf_jeton" value="([a-f0-9]+)"/', $page['corps'], $m);
    return $m[1] ?? '';
}

$chefCompte = NutritionnisteChef::trouverPremier();
$karimCompte = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarahCompte = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

nettoyer($db);
try {
    // ==================================================================
    section('Page d\'accueil publique');
    // ==================================================================
    // Un nutritionniste désactivé ne doit pas apparaître dans « Notre équipe ».
    $inactif = $chefCompte->ajouterNutritionniste(['nom' => 'Inactif', 'prenom' => 'Zohir', 'email' => 'zohir' . DOMAINE,
        'telephone' => '0699 99 99 99', 'specialite' => 'Spécialité cachée'], 'Provisoire1');
    $chefCompte->desactiverCompte($inactif);

    $visiteur = new Navigateur($base);
    verifier('adresse de base → page d\'accueil publique', redirigeVers($visiteur->get(''), 'accueil/index'));
    $r = $visiteur->get('accueil/index');
    $html = $r['corps'];
    verifier('accueil : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($html));
    verifier('titre, meta description et langue', str_contains($html, '<title>Clinique de nutrition et suivi personnalisé — Nutrition</title>')
        && str_contains($html, '<meta name="description"') && str_contains($html, '<html lang="fr">'));
    verifierEgal('un seul titre h1', 1, substr_count($html, '<h1'));
    foreach (['Nos services', 'Comment ça marche', 'Notre équipe', 'Horaires et contact'] as $titreSection) {
        verifier("section « $titreSection »", str_contains($html, '>' . $titreSection . '</h2>'));
    }
    verifier('boutons « Se connecter » et « S\'inscrire »', str_contains($html, 'route=auth/connexion') && str_contains($html, 'route=inscription/formulaire'));
    verifier('4 services avec icônes', substr_count($html, 'class="carte carte-service h-100"') === 4);
    // Phase 8E : compteurs animés = vrais nombres lus en base (le serveur écrit la valeur finale).
    $chiffre = fn (int $n): string => '<span class="chiffre-valeur" data-compteur>' . App\Core\Format::nombre((float) $n, 0) . '</span>';
    verifier('phase 8E : compteurs recettes, aliments et nutritionnistes = nombres réels',
        str_contains($html, $chiffre(App\Models\Recette::compterRecherche('', null, null, null)))
        && str_contains($html, $chiffre(App\Models\Aliment::compterRecherche('', null, null)))
        && str_contains($html, $chiffre(count(App\Models\Nutritionniste::trouverActifs()))));
    verifier('équipe : les 3 nutritionnistes actifs avec titre et spécialité',
        str_contains($html, 'Amina Benali') && str_contains($html, 'Karim Haddad') && str_contains($html, 'Sarah Meziane')
        && str_contains($html, 'Nutritionniste chef') && str_contains($html, 'Nutrition sportive'));
    verifier('équipe : le compte désactivé n\'apparaît pas', !str_contains($html, 'Zohir') && !str_contains($html, 'Spécialité cachée'));
    verifier('aucun e-mail de l\'équipe', !str_contains($html, '@nutrition.dz') || substr_count($html, '@nutrition.dz') === substr_count($html, CLINIQUE_EMAIL));
    verifier('aucun téléphone de l\'équipe', !str_contains($html, '0550 12 34 56') && !str_contains($html, '0661 23 45 67')
        && !str_contains($html, '0770 34 56 78') && !str_contains($html, '0699 99 99 99'));
    verifier('coordonnées de la clinique (config.php)', str_contains($html, e(CLINIQUE_ADRESSE)) && str_contains($html, CLINIQUE_TELEPHONE)
        && str_contains($html, CLINIQUE_EMAIL) && str_contains($html, 'Vendredi'));
    verifier('aucune ressource externe (pas de CDN, pas de photo)', !preg_match('/(src|href)="https?:\/\//', $html) && !preg_match('/<img[^>]+\.(jpe?g|png|webp)/i', $html));
    verifier('aucun mot anglais visible courant', !preg_match('/>\s*(Login|Sign up|Register|Home|Team|Services)\s*</', $html));

    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    verifier('nutritionniste connecté : accueil → tableau de bord', redirigeVers($karim->get('accueil/index'), 'tableau-de-bord/index'));
    verifier('nutritionniste connecté : inscription → tableau de bord', redirigeVers($karim->get('inscription/formulaire'), 'tableau-de-bord/index'));
    $r = $visiteur->get('auth/connexion');
    verifier('connexion : liens « S\'inscrire » et « Retour à l\'accueil »', str_contains($r['corps'], 'Pas encore de compte ?')
        && str_contains($r['corps'], 'route=inscription/formulaire') && str_contains($r['corps'], 'Retour à l\'accueil'));

    // ==================================================================
    section('Formulaire d\'inscription : contrôles');
    // ==================================================================
    $r = $visiteur->get('inscription/formulaire');
    verifier('formulaire : 200 sans erreur PHP, aucune ressource externe', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && !preg_match('/(src|href)="https?:\/\//', $r['corps']));
    verifier('case de consentement (loi n° 18-07) et champ piège caché', str_contains($r['corps'], 'loi n° 18-07')
        && str_contains($r['corps'], 'name="site_web"') && str_contains($r['corps'], 'class="champ-piege"'));
    verifier('nutritionnistes actifs proposés, « Sans préférence » par défaut', str_contains($r['corps'], '<option value="">Sans préférence</option>')
        && str_contains($r['corps'], 'Sarah Meziane') && !str_contains($r['corps'], 'Zohir'));
    $jeton = jetonDe($r);
    verifierEgal('GET sur l\'enregistrement → 405', 405, $visiteur->get('inscription/enregistrer')['code']);
    verifierEgal('envoi sans jeton CSRF → 403', 403, $visiteur->requete('POST', 'inscription/enregistrer', formulaire('Sansjeton'))['code']);

    $r = envoyer($visiteur, $jeton, formulaire('Rapide'));
    verifier('envoi immédiat → 422 « trop vite » (RG23)', $r['code'] === 422 && str_contains($r['corps'], 'envoyé trop vite'));
    verifierEgal('… aucun compte créé', false, Utilisateur::trouverParEmail('rapide' . DOMAINE) !== null);

    // Les navigateurs suivants affichent le formulaire maintenant ; on attend une seule fois 3 secondes.
    $navigateurs = [];
    foreach (['piege', 'mineur', 'consent', 'doublon', 'xss', 'nadia', 'omar', 'limite1', 'limite2', 'limite3', 'limite4'] as $cle) {
        $navigateurs[$cle] = new Navigateur($base);
        $navigateurs[$cle . '_jeton'] = jetonDe($navigateurs[$cle]->get('inscription/formulaire'));
    }
    $jeton = jetonDe($visiteur->get('inscription/formulaire'));
    sleep(Inscription::DELAI_MINIMUM);

    $r = envoyer($navigateurs['piege'], $navigateurs['piege_jeton'], formulaire('Robot', ['site_web' => 'http://pub.example']));
    verifier('champ piège rempli → 422, aucun compte', $r['code'] === 422 && str_contains($r['corps'], 'pas pu être envoyée')
        && Utilisateur::trouverParEmail('robot' . DOMAINE) === null);

    $dixSeptAns = (new DateTimeImmutable('today'))->modify('-17 years')->format('Y-m-d');
    $r = envoyer($navigateurs['mineur'], $navigateurs['mineur_jeton'], formulaire('Mineur', ['date_naissance' => $dixSeptAns]));
    verifier('RG21 : 17 ans → 422 avec le message pour les mineurs', $r['code'] === 422
        && str_contains($r['corps'], 'réservée aux personnes majeures') && str_contains($r['corps'], 'is-invalid'));

    $r = envoyer($navigateurs['consent'], $navigateurs['consent_jeton'], formulaire('Sansaccord', ['consentement' => '', 'motif' => 'Motif conservé']));
    verifier('consentement non coché → 422 avec le message', $r['code'] === 422 && str_contains($r['corps'], 'Votre accord est nécessaire'));
    verifier('saisie conservée (prénom, motif), mot de passe jamais réaffiché', str_contains($r['corps'], 'value="Sansaccord"')
        && str_contains($r['corps'], 'Motif conservé') && !str_contains($r['corps'], 'Secret123'));

    $r = envoyer($navigateurs['doublon'], $navigateurs['doublon_jeton'], formulaire('Doublon', ['email' => 'k.haddad@nutrition.dz']));
    verifier('e-mail déjà utilisé → 422 « Un compte existe déjà »', $r['code'] === 422 && str_contains($r['corps'], 'Un compte existe déjà'));

    // ==================================================================
    section('Inscription réussie et page d\'attente');
    // ==================================================================
    $nadia = $navigateurs['nadia'];
    $r = envoyer($nadia, $navigateurs['nadia_jeton'], formulaire('Nadia', ['nutritionniste_souhaite_id' => (string) $sarahCompte->getId(),
        'motif' => 'Diabète gestationnel']));
    verifier('inscription → 302 vers la page d\'attente', redirigeVers($r, 'patient/bienvenue'));
    $compteNadia = Utilisateur::trouverParEmail('nadia' . DOMAINE);
    verifier('compte créé sans nutritionniste', $compteNadia !== null && $compteNadia->getNutritionnisteId() === null);
    $demandeNadia = $compteNadia->getDemandeInscription();
    $ipServeur = (string) $db->query('SELECT adresse_ip FROM demande WHERE id = ' . $demandeNadia->getId())->fetchColumn();
    verifier('demande d\'inscription avec l\'adresse IP du visiteur', $ipServeur !== '');

    $r = $nadia->get('patient/bienvenue');
    verifier('connexion automatique : page d\'attente 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('« Votre inscription est en cours de traitement », souhait et contact de la clinique',
        str_contains($r['corps'], 'Votre inscription est en cours de traitement') && str_contains($r['corps'], 'Votre souhait : Sarah Meziane')
        && str_contains($r['corps'], CLINIQUE_TELEPHONE));
    verifier('navigation réduite : Bienvenue, Demandes, Mon compte', str_contains($r['corps'], 'route=patient/bienvenue')
        && !str_contains($r['corps'], 'route=patient/aujourdhui') && !str_contains($r['corps'], 'route=patient/historique'));
    verifier('adresse de base → page d\'attente', redirigeVers($nadia->get(''), 'patient/bienvenue'));
    foreach (['patient/aujourdhui', 'patient/programme', 'patient/historique', 'patient/repas&id=1', 'patient/nouvelle-demande'] as $route) {
        verifier("$route → redirigé vers la page d'attente", redirigeVers($nadia->get($route), 'patient/bienvenue'));
    }
    $jetonNadia = jetonDe($nadia->get('patient/demandes'));
    $r = $nadia->requete('POST', 'suivi/enregistrer-json&repas=1', ['csrf_jeton' => $jetonNadia, 'statut' => 'realise'], ['Accept: application/json']);
    verifierEgal('suivi d\'un repas (JSON) → 403', 403, $r['code']);
    $r = $nadia->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $jetonNadia, 'type' => 'autre', 'motif' => str_repeat('x', 30)]);
    verifier('envoi d\'une demande → redirigé, rien d\'enregistré', redirigeVers($r, 'patient/bienvenue') && count($compteNadia->getDemandes()) === 1);
    $r = $nadia->get('patient/demandes');
    verifier('« Mes demandes » : l\'inscription en attente, sans bouton « Nouvelle demande »', $r['code'] === 200
        && str_contains($r['corps'], 'Inscription') && str_contains($r['corps'], 'En attente') && !str_contains($r['corps'], 'route=patient/nouvelle-demande'));
    $r = $nadia->get('compte/index');
    verifier('« Mon compte » : « Aucun pour l\'instant »', $r['code'] === 200 && str_contains($r['corps'], 'Aucun pour l\'instant'));
    verifier('déjà connectée : le formulaire d\'inscription renvoie vers la page d\'attente', redirigeVers($nadia->get('inscription/formulaire'), 'patient/bienvenue'));

    // ==================================================================
    section('RG23 : au plus 3 inscriptions par heure et par adresse');
    // ==================================================================
    $r = envoyer($navigateurs['xss'], $navigateurs['xss_jeton'], formulaire('Xss', ['nom' => XSS, 'motif' => XSS]));
    verifier('inscription avec du HTML dans le nom et le motif → acceptée (texte)', redirigeVers($r, 'patient/bienvenue'));
    $r = envoyer($navigateurs['omar'], $navigateurs['omar_jeton'], formulaire('Omar'));
    verifier('inscription d\'Omar → acceptée', redirigeVers($r, 'patient/bienvenue'));
    // D'autres inscriptions ont pu être faites à la main depuis cette adresse : on complète jusqu'à 3.
    $compter = fn (): int => Demande::compterInscriptionsRecentes($ipServeur);
    $numero = 1;
    while ($compter() < Inscription::LIMITE_PAR_HEURE && $numero <= 3) {
        envoyer($navigateurs['limite' . $numero], $navigateurs['limite' . $numero . '_jeton'], formulaire('Limite' . $numero));
        $numero++;
    }
    verifierEgal('3 inscriptions dans l\'heure depuis cette adresse', Inscription::LIMITE_PAR_HEURE, $compter());
    $r = envoyer($navigateurs['limite4'], $navigateurs['limite4_jeton'], formulaire('Limite4'));
    verifier('inscription suivante → 422 « Trop d\'inscriptions »', $r['code'] === 422 && str_contains($r['corps'], e('Trop d\'inscriptions'))
        && Utilisateur::trouverParEmail('limite4' . DOMAINE) === null);

    // ==================================================================
    section('Chef : liste des demandes, patients en attente, dossier');
    // ==================================================================
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    $r = $chef->get('demandes/liste&type=inscription');
    verifier('demandes filtrées « Inscription » : badge, Nadia et la démonstration (Nadia Saadi)', $r['code'] === 200
        && str_contains($r['corps'], 'badge-inscription') && str_contains($r['corps'], 'Nadia Http') && str_contains($r['corps'], 'Nadia Saadi'));
    verifier('XSS échappé dans la liste du chef', !str_contains($r['corps'], XSS) && str_contains($r['corps'], e(XSS)));
    $r = $chef->get('tableau-de-bord/index');
    verifier('tableau de bord : « dont N inscriptions »', preg_match('/dont \d+\s+inscriptions?/', $r['corps']) === 1);
    $r = $chef->get('patients/liste&nutritionniste=aucun');
    verifier('« Tous les patients » filtrés « En attente d\'affectation »', $r['code'] === 200
        && str_contains($r['corps'], 'Http Nadia') && str_contains($r['corps'], 'Inscription en attente')
        && !str_contains($r['corps'], 'Boudiaf') && str_contains($r['corps'], '<option value="aucun" selected>'));
    $r = $chef->get('patients/voir&id=' . $compteNadia->getId());
    verifier('dossier : 200, « À compléter lors de la première consultation », consentement daté', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && substr_count($r['corps'], 'À compléter lors de la première consultation') >= 4 && str_contains($r['corps'], 'consentement (loi n° 18-07) donné le'));
    verifier('dossier : « Traiter l\'inscription », pas de « Nouveau programme »', str_contains($r['corps'], 'Traiter l\'inscription')
        && !str_contains($r['corps'], 'route=programmes/creer'));
    verifier('création d\'un programme par l\'URL → renvoyé vers le dossier', redirigeVers($chef->get('programmes/creer&patient=' . $compteNadia->getId()), 'patients/voir&id=' . $compteNadia->getId()));
    $r = $chef->get('demandes/voir&id=' . $demandeNadia->getId());
    verifier('page de l\'inscription : motif, « Valider l\'inscription », souhait présélectionné', $r['code'] === 200
        && str_contains($r['corps'], 'Inscription de Nadia Http') && str_contains($r['corps'], 'Diabète gestationnel')
        && str_contains($r['corps'], 'Valider l\'inscription')
        && preg_match('/<option value="' . $sarahCompte->getId() . '" selected>/', $r['corps']) === 1);

    // ==================================================================
    section('Nutritionnistes : jamais de patient sans nutritionniste');
    // ==================================================================
    verifierEgal('Karim : dossier de Nadia → 403', 403, $karim->get('patients/voir&id=' . $compteNadia->getId())['code']);
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    verifierEgal('Sarah (souhaitée) : dossier de Nadia → 403', 403, $sarah->get('patients/voir&id=' . $compteNadia->getId())['code']);
    verifier('Sarah : Nadia absente de « Mes patients », même avec le filtre « aucun »',
        !str_contains($sarah->get('patients/liste&nutritionniste=aucun&etat=tous')['corps'], 'Http Nadia'));
    verifierEgal('Karim : programme pour Nadia → 403', 403, $karim->get('programmes/creer&patient=' . $compteNadia->getId())['code']);
    verifierEgal('Karim : page de l\'inscription → 403 (RG18)', 403, $karim->get('demandes/voir&id=' . $demandeNadia->getId())['code']);

    // ==================================================================
    section('Validation de l\'inscription par le chef');
    // ==================================================================
    $jetonChef = jetonDe($chef->get('demandes/voir&id=' . $demandeNadia->getId()));
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNadia->getId(), ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => '']);
    verifier('validation sans nutritionniste → refusée, demande toujours en attente', redirigeVers($r, 'demandes/voir&id=' . $demandeNadia->getId())
        && Demande::trouverParId($demandeNadia->getId())->estEnAttente());
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNadia->getId(), ['csrf_jeton' => $jetonChef,
        'nutritionniste_id' => (string) $sarahCompte->getId(), 'reponse' => 'Mme Meziane vous appelle cette semaine.']);
    verifier('validation → redirigée vers la demande', redirigeVers($r, 'demandes/voir&id=' . $demandeNadia->getId()));
    verifier('message « Inscription validée »', str_contains($chef->get('demandes/voir&id=' . $demandeNadia->getId())['corps'], 'Inscription validée'));
    verifierEgal('Nadia est suivie par Sarah', $sarahCompte->getId(), Utilisateur::trouverParId($compteNadia->getId())->getNutritionnisteId());
    verifier('adresse de base → « Aujourd\'hui »', redirigeVers($nadia->get(''), 'patient/aujourdhui'));
    $r = $nadia->get('patient/aujourdhui');
    verifier('Nadia : « Aujourd\'hui » 200 avec l\'état vide, navigation complète', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'Aucun programme pour l\'instant') && str_contains($r['corps'], 'route=patient/historique'));
    verifier('page d\'attente → « Aujourd\'hui »', redirigeVers($nadia->get('patient/bienvenue'), 'patient/aujourdhui'));
    verifier('« Mes demandes » : inscription acceptée avec la réponse', str_contains($nadia->get('patient/demandes')['corps'], 'Mme Meziane vous appelle cette semaine.'));
    $r = $sarah->get('patients/voir&id=' . $compteNadia->getId());
    verifier('Sarah : dossier 200, historique « Inscription en ligne validée »', $r['code'] === 200
        && str_contains($r['corps'], 'Inscription en ligne validée : suivi(e) par <strong>Sarah Meziane</strong>'));

    // ==================================================================
    section('Refus de l\'inscription');
    // ==================================================================
    $omarCompte = Utilisateur::trouverParEmail('omar' . DOMAINE);
    $demandeOmar = $omarCompte->getDemandeInscription();
    $jetonChef = jetonDe($chef->get('demandes/voir&id=' . $demandeOmar->getId()));
    $chef->requete('POST', 'demandes/refuser&id=' . $demandeOmar->getId(), ['csrf_jeton' => $jetonChef, 'reponse' => '']);
    verifier('refus sans réponse → la demande reste en attente (RG20)', Demande::trouverParId($demandeOmar->getId())->estEnAttente());
    $chef->requete('POST', 'demandes/refuser&id=' . $demandeOmar->getId(), ['csrf_jeton' => $jetonChef,
        'reponse' => 'Votre motif relève d\'un suivi médical : appelez-nous pour être orienté.']);
    verifier('refus avec réponse → demande refusée', Demande::trouverParId($demandeOmar->getId())->getStatut() === Demande::STATUT_REFUSEE);
    $omar = $navigateurs['omar'];
    $r = $omar->get('patient/bienvenue');
    verifier('Omar : page d\'attente avec le refus, la réponse du chef et le contact', $r['code'] === 200
        && str_contains($r['corps'], 'Votre inscription n\'a pas été acceptée') && str_contains($r['corps'], 'appelez-nous pour être orienté')
        && str_contains($r['corps'], CLINIQUE_TELEPHONE));
    verifier('Omar : toujours limité (Aujourd\'hui → page d\'attente)', redirigeVers($omar->get('patient/aujourdhui'), 'patient/bienvenue'));
    $r = $chef->get('patients/liste&nutritionniste=aucun');
    verifier('chef : Omar « Inscription refusée » dans les patients en attente d\'affectation', str_contains($r['corps'], 'Inscription refusée'));
    $r = $chef->get('patients/voir&id=' . $omarCompte->getId());
    verifier('dossier d\'Omar : bouton « Affecter » (le chef peut revenir sur sa décision)', str_contains($r['corps'], '> Affecter'));
} finally {
    nettoyer($db);
}

section('Nettoyage');
verifierEgal('aucun compte de test ne reste', 0, (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%" . DOMAINE . "'")->fetchColumn());

resume();
