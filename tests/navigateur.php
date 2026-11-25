<?php

/**
 * Outils communs aux tests HTTP : un « navigateur » minimal (cookies, jetons CSRF)
 * et quelques fonctions de vérification. Vérifie aussi que le serveur répond.
 * Utilisation : require __DIR__ . "/navigateur.php"; (après outils.php)
 */

declare(strict_types=1);

// Adresse de l'application : http://localhost/<nom du dossier du projet>/ (comme BASE_URL, elle suit
// le nom du dossier ; une autre adresse peut être passée en premier argument).
define('BASE', 'http://localhost/' . rawurlencode(basename(dirname(__DIR__))) . '/');
$base = $argv[1] ?? BASE;

/**
 * Navigateur minimal : garde ses cookies dans un fichier, ne suit pas les redirections.
 */
final class Navigateur
{
    private string $cookies;

    public function __construct(private string $base)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'nutrition_cookies_');
    }

    public function __destruct()
    {
        @unlink($this->cookies);
    }

    /** @return array{code: int, corps: string, redirection: string, entetes: string} */
    public function requete(string $methode, string $route, array $donnees = [], array $entetes = []): array
    {
        $url = $this->base . ($route === '' ? '' : 'index.php?route=' . $route);
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $entetes,
        ]);
        if ($methode === 'POST') {
            curl_setopt($c, CURLOPT_POST, true);
            curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($donnees));
        }
        $reponse = curl_exec($c);
        if ($reponse === false) {
            throw new RuntimeException('Serveur injoignable : ' . curl_error($c));
        }
        $tailleEntetes = curl_getinfo($c, CURLINFO_HEADER_SIZE);
        $resultat = [
            'code' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE),
            'entetes' => substr($reponse, 0, $tailleEntetes),
            'corps' => substr($reponse, $tailleEntetes),
            'redirection' => (string) curl_getinfo($c, CURLINFO_REDIRECT_URL),
        ];
        curl_close($c);
        return $resultat;
    }

    public function get(string $route): array
    {
        return $this->requete('GET', $route);
    }

    /** Lit le jeton CSRF présent dans une page (champ caché). */
    public function jeton(string $route): string
    {
        $page = $this->get($route);
        preg_match('/name="csrf_jeton" value="([a-f0-9]+)"/', $page['corps'], $m);
        return $m[1] ?? '';
    }

    /** Se connecte avec le formulaire, comme un utilisateur. */
    public function connecter(string $email, string $motDePasse): array
    {
        $jeton = $this->jeton('auth/connexion');
        return $this->requete('POST', 'auth/connexion', ['csrf_jeton' => $jeton, 'email' => $email, 'mot_de_passe' => $motDePasse]);
    }
}

/** La page ne contient-elle aucun message d'erreur PHP ? */
function sansErreurPhp(string $html): bool
{
    return !preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught|Stack trace)\b/', $html);
}

function redirigeVers(array $reponse, string $route): bool
{
    return $reponse['code'] === 302 && str_ends_with($reponse['redirection'], 'route=' . $route);
}

// Le serveur répond-il ?
try {
    (new Navigateur($base))->get('auth/connexion');
} catch (RuntimeException $e) {
    echo "IGNORÉ : {$e->getMessage()} — démarrez WAMP puis relancez ce test.\n";
    exit(1);
}
