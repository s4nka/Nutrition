<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Validator;
use DateTimeImmutable;

/**
 * Inscription en ligne d'un nouveau patient (phase 8B, demande de l'encadrante).
 *
 * Classe NON persistante (comme TableauDeBord) : elle porte les données du formulaire
 * public « S'inscrire », les vérifie, puis crée le compte. Ce qui est enregistré, ce
 * sont un Patient (sans nutritionniste) et une Demande de type « inscription ».
 *
 * Règles :
 * - RG21 : l'inscription en ligne est réservée aux personnes majeures (18 ans et plus) ;
 *   un mineur est inscrit à la clinique par un nutritionniste ;
 * - RG22 : le compte (utilisateur + patient SANS nutritionniste) et la demande
 *   d'inscription sont écrits dans UNE transaction : tout ou rien ;
 * - RG23 : protections sans serveur de courrier : champ piège invisible, envoi refusé
 *   moins de 3 secondes après l'affichage, au plus 3 inscriptions par heure et par
 *   adresse IP, e-mail unique ;
 * - consentement obligatoire au traitement des données (loi n° 18-07).
 */
final class Inscription extends Model
{
    /** RG21 : âge minimal pour s'inscrire seul(e) en ligne. */
    public const AGE_MINIMUM = 18;

    /** Âge maximal plausible (même borne que le dossier patient). */
    public const AGE_MAXIMUM = 120;

    /** RG23 : délai minimal (en secondes) entre l'affichage du formulaire et son envoi. */
    public const DELAI_MINIMUM = 3;

    /** RG23 : nombre maximal d'inscriptions par heure depuis une même adresse IP. */
    public const LIMITE_PAR_HEURE = 3;

    /**
     * RG23 : nom du champ piège. Il est caché aux personnes (CSS) mais les robots qui
     * remplissent tous les champs le remplissent aussi : un formulaire où il n'est pas
     * vide est refusé.
     */
    public const CHAMP_PIEGE = 'site_web';

    /** Texte de la case à cocher obligatoire (affiché tel quel dans le formulaire). */
    public const TEXTE_CONSENTEMENT = 'J\'accepte que mes données personnelles et de santé soient traitées par la clinique '
        . 'pour mon suivi nutritionnel (loi n° 18-07 relative à la protection des personnes physiques '
        . 'dans le traitement des données à caractère personnel).';

    /** Champs texte lus dans le formulaire (les mots de passe sont lus à part, sans trim). */
    private const CHAMPS = ['nom', 'prenom', 'sexe', 'date_naissance', 'telephone', 'email',
        'nutritionniste_souhaite_id', 'motif', 'consentement', 'allergies', self::CHAMP_PIEGE];

    /** @var array<string, string> valeurs saisies */
    private array $donnees = [];

    private string $motDePasse;
    private string $confirmation;

    /**
     * Phase 8D : allergies ou intolérances connues (facultatif), saisies par étiquettes.
     * @var PatientExclusion[]
     */
    private array $exclusions = [];
    /** @var string[] erreurs de lecture des étiquettes */
    private array $erreursExclusions = [];

    /** Vrai seulement après un appel réussi à valider() : enregistrer() l'exige. */
    private bool $validee = false;

    /** @param array<string, mixed> $saisie données du formulaire (en général $_POST) */
    public function __construct(array $saisie)
    {
        foreach (self::CHAMPS as $champ) {
            $valeur = $saisie[$champ] ?? '';
            $this->donnees[$champ] = is_scalar($valeur) ? trim((string) $valeur) : '';
        }
        $this->motDePasse = is_string($saisie['mot_de_passe'] ?? null) ? $saisie['mot_de_passe'] : '';
        $this->confirmation = is_string($saisie['mot_de_passe_confirmation'] ?? null) ? $saisie['mot_de_passe_confirmation'] : '';
        [$this->exclusions, $this->erreursExclusions] = PatientExclusion::depuisSaisie($saisie['exclusions'] ?? []);
    }

    // ------------------------------------------------------------------
    // Vérification
    // ------------------------------------------------------------------

    /**
     * Vérifie l'inscription et renvoie les erreurs par champ, en français.
     * La clé « general » porte les refus anti-abus (RG23), affichés en haut du formulaire.
     *
     * @param int|null    $afficheeA horodatage de l'affichage du formulaire (gardé en session), null = inconnu
     * @param string|null $adresseIp adresse de l'internaute ; null = pas de limite (données de démonstration)
     * @param int|null    $maintenant horodatage actuel (null = time() ; paramètre utile aux tests)
     * @return array<string, string> champ => message (vide si tout est correct)
     */
    public function valider(?int $afficheeA, ?string $adresseIp, ?int $maintenant = null): array
    {
        $this->validee = false;
        $maintenant ??= time();

        // RG23 — protections contre les envois automatiques, vérifiées en premier :
        // un robot n'a pas besoin de savoir quel champ est faux.
        if ($this->donnees[self::CHAMP_PIEGE] !== '') {
            return ['general' => 'Votre inscription n\'a pas pu être envoyée. Réessayez, ou appelez la clinique au '
                . CLINIQUE_TELEPHONE . '.'];
        }
        if ($afficheeA === null || $maintenant - $afficheeA < self::DELAI_MINIMUM) {
            return ['general' => 'Le formulaire a été envoyé trop vite. Vérifiez vos informations, puis envoyez-le de nouveau.'];
        }
        if ($adresseIp !== null && Demande::compterInscriptionsRecentes($adresseIp) >= self::LIMITE_PAR_HEURE) {
            return ['general' => 'Trop d\'inscriptions ont été envoyées depuis cette connexion. Réessayez dans une heure, '
                . 'ou appelez la clinique au ' . CLINIQUE_TELEPHONE . '.'];
        }

        // Identité et compte (mêmes règles que le dossier patient et « Mon compte »).
        $v = (new Validator($this->donnees + ['mot_de_passe' => $this->motDePasse, 'mot_de_passe_confirmation' => $this->confirmation]))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 100)
            ->obligatoire('prenom', 'Le prénom')->longueurMax('prenom', 100)
            ->obligatoire('sexe', 'Le sexe')->dansListe('sexe', array_keys(Patient::SEXES))
            ->obligatoire('date_naissance', 'La date de naissance')->date('date_naissance')
            ->obligatoire('telephone', 'Le téléphone')->telephone('telephone')
            ->obligatoire('email', 'L\'e-mail')->email('email')->longueurMax('email', 190)
            ->unique('email', 'utilisateur', 'email', 'Un compte existe déjà avec cette adresse e-mail. '
                . 'Connectez-vous, ou appelez la clinique si vous avez oublié votre mot de passe.')
            ->obligatoire('mot_de_passe', 'Le mot de passe')->motDePasse('mot_de_passe')
            ->obligatoire('mot_de_passe_confirmation', 'La confirmation du mot de passe')
            ->identique('mot_de_passe', 'mot_de_passe_confirmation', 'Les deux mots de passe ne sont pas identiques.')
            ->longueurMax('motif', Demande::MOTIF_INSCRIPTION_LONGUEUR_MAX)
            ->longueurMax('allergies', 2000);

        if ($this->erreursExclusions !== []) {
            $v->ajouterErreur('exclusions', implode(' ', $this->erreursExclusions));
        }

        $this->verifierAge($v);

        // Nutritionniste souhaité : facultatif (« Sans préférence » = vide), sinon un compte actif de l'équipe.
        $souhait = $this->donnees['nutritionniste_souhaite_id'];
        if ($souhait !== '') {
            $nutritionniste = ctype_digit($souhait) ? Utilisateur::trouverParId((int) $souhait) : null;
            if (!$nutritionniste instanceof Nutritionniste || !$nutritionniste->estActif()) {
                $v->ajouterErreur('nutritionniste_souhaite_id', 'Choisissez un nutritionniste de la liste, ou « Sans préférence ».');
            }
        }

        if ($this->donnees['consentement'] !== '1') {
            $v->ajouterErreur('consentement', 'Votre accord est nécessaire pour que la clinique puisse assurer votre suivi.');
        }

        $this->validee = $v->estValide();
        return $v->getErreurs();
    }

    /**
     * RG21 : date dans le passé, âge plausible, et au moins 18 ans le jour de l'inscription.
     */
    private function verifierAge(Validator $v): void
    {
        $naissance = Validator::lireDate($this->donnees['date_naissance']);
        if ($naissance === null) {
            return;   // déjà signalé par obligatoire() ou date()
        }
        $aujourdhui = new DateTimeImmutable('today');
        if ($naissance >= $aujourdhui) {
            $v->ajouterErreur('date_naissance', 'La date de naissance doit être dans le passé.');
            return;
        }
        $age = $naissance->diff($aujourdhui)->y;
        if ($age < self::AGE_MINIMUM) {
            $v->ajouterErreur('date_naissance', 'L\'inscription en ligne est réservée aux personnes majeures (18 ans et plus). '
                . 'Un enfant ou un adolescent est inscrit à la clinique par un nutritionniste, avec ses parents : '
                . 'appelez-nous au ' . CLINIQUE_TELEPHONE . ' pour prendre rendez-vous.');
        } elseif ($age > self::AGE_MAXIMUM) {
            $v->ajouterErreur('date_naissance', 'Vérifiez la date de naissance : l\'âge doit être inférieur à ' . self::AGE_MAXIMUM . ' ans.');
        }
    }

    // ------------------------------------------------------------------
    // Enregistrement
    // ------------------------------------------------------------------

    /**
     * Crée le compte du patient et sa demande d'inscription, dans UNE transaction (RG22) :
     * 1. ligne « utilisateur » + ligne « patient » (sans nutritionniste, consentement daté) ;
     * 2. allergies et exclusions déclarées (phase 8D), déclarées par le patient lui-même ;
     * 3. ligne « demande » de type inscription (souhait, motif, adresse IP).
     * Si l'étape 2 échoue (par exemple le nutritionniste souhaité a été désactivé entre
     * l'affichage et l'envoi), l'étape 1 est annulée : aucun compte sans demande.
     *
     * @param string|null $adresseIp adresse de l'internaute (RG23), null pour la démonstration
     * @throws \LogicException si valider() n'a pas été appelée avec succès avant
     * @throws \DomainException si la demande ne peut pas être écrite (le compte est alors annulé)
     */
    public function enregistrer(?string $adresseIp): Patient
    {
        if (!$this->validee) {
            throw new \LogicException('L\'inscription doit être validée avant d\'être enregistrée.');
        }
        return self::enTransaction(function () use ($adresseIp): Patient {
            $patient = new Patient();
            $patient->modifierInformations([
                'nom' => $this->donnees['nom'],
                'prenom' => $this->donnees['prenom'],
                'email' => $this->donnees['email'],
                'sexe' => $this->donnees['sexe'],
                'date_naissance' => $this->donnees['date_naissance'],
                'telephone' => $this->donnees['telephone'],
                'allergies' => $this->donnees['allergies'],
            ]);
            $patient->inscrire($this->motDePasse);
            // Phase 8D : allergies déclarées par la personne elle-même, dans la MÊME transaction.
            PatientExclusion::synchroniser($patient->getId(), $this->exclusions, $patient);
            Demande::creerInscription($patient, $this->getSouhaiteId(), $this->donnees['motif'], $adresseIp);
            return $patient;
        });
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    /**
     * Valeurs à réafficher dans le formulaire après une erreur.
     * Les mots de passe et le champ piège ne sont jamais renvoyés.
     *
     * @return array<string, string>
     */
    public function getValeurs(): array
    {
        $valeurs = $this->donnees;
        unset($valeurs[self::CHAMP_PIEGE]);
        return $valeurs;
    }

    /** Étiquettes à réafficher après une erreur (noms relus en base). @return array[] */
    public function getEtiquettes(): array
    {
        return array_map(fn (PatientExclusion $e) => $e->versEtiquette(), $this->exclusions);
    }

    /** Nutritionniste souhaité (null = « Sans préférence »). */
    public function getSouhaiteId(): ?int
    {
        $souhait = $this->donnees['nutritionniste_souhaite_id'];
        return ctype_digit($souhait) ? (int) $souhait : null;
    }
}
