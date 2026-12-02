<?php
/**
 * Page d'erreur 500, autonome (elle ne dépend d'aucun gabarit ni de la base,
 * qui peuvent justement être la cause de l'erreur).
 * En mode « dev », le détail technique est affiché ; en « prod », il est
 * seulement écrit dans logs/php-erreurs.log.
 * Variable : $e (Throwable).
 */
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Erreur — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="page-connexion">
<main class="connexion-conteneur">
    <div class="carte-connexion text-center">
        <p class="code-erreur mb-1">Erreur 500</p>
        <h1 class="h4">Une erreur inattendue est survenue</h1>
        <p class="text-body-secondary">Veuillez réessayer dans quelques instants. Si le problème persiste, contactez le responsable de la clinique.</p>
        <a href="<?= e(BASE_URL) ?>" class="btn btn-primary">Retour à l'accueil</a>
        <?php if (ENV === 'dev'): ?>
            <div class="alert alert-warning text-start mt-4 small mb-0">
                <strong>Détail (mode développement) :</strong><br>
                <?= e(get_class($e)) ?> : <?= e($e->getMessage()) ?><br>
                <?= e($e->getFile()) ?> : ligne <?= e((string) $e->getLine()) ?>
                <pre class="mt-2 mb-0 small text-wrap"><?= e($e->getTraceAsString()) ?></pre>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
