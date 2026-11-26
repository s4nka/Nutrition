<?php

/**
 * Bibliothèque initiale de plats algériens (cahier des charges §8.2) — ligne de commande.
 *
 * Utilisation : C:\wamp64\bin\php\php8.3.28\php.exe database/seed_recettes_algeriennes.php
 * Prérequis   : installer.php puis import_ciqual.php (les ingrédients sont des aliments Ciqual).
 *
 * - Ré-exécutable : une recette qui porte déjà le même nom est mise à jour, pas dupliquée.
 * - Auteur des recettes : le compte du nutritionniste chef.
 * - Les ingrédients désignent des aliments Ciqual par leur CODE ; le nom Ciqual attendu est
 *   vérifié : en cas d'écart, le script s'arrête (aucune valeur n'est devinée).
 * - Les ingrédients typiques absents de Ciqual sont créés comme aliments personnalisés dont
 *   les valeurs sont COPIÉES de l'aliment Ciqual le plus proche (indiqué dans la remarque).
 *   Aucune valeur nutritionnelle n'est saisie à la main dans ce script.
 * - Quantités : poids cru de partie comestible, pour une recette familiale. L'eau de cuisson
 *   n'est pas comptée (elle n'apporte pas d'énergie) ; elle est indiquée dans les étapes.
 * - Ces quantités sont des estimations standard, à faire valider par un professionnel.
 *
 * À la fin, un rapport affiche les apports par portion et signale les valeurs à vérifier.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script s\'exécute uniquement en ligne de commande.');
}

require dirname(__DIR__) . '/app/demarrage.php';

use App\Core\Database;
use App\Core\Format;
use App\Models\Aliment;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\NutritionnisteChef;
use App\Models\Recette;

// ----------------------------------------------------------------------
// 1. Aliments Ciqual utilisés : alias => [code Ciqual, nom Ciqual exact]
// ----------------------------------------------------------------------
const ALIMENTS_CIQUAL = [
    'semoule' => [9610, 'Semoule de blé dur, crue'],
    'graine_couscous' => [9681, 'Graine de couscous (semoule de blé dur précuite), à cuire'],
    'frik' => [51510, 'Frik (blé dur immature concassé), cru'],
    'pates_seches' => [9810, 'Pâtes sèches, standard, crues'],
    'pain_azyme' => [7114, 'Pain azyme, préemballé'],
    'farine' => [9436, 'Farine de blé tendre ou froment T55 (pour pains)'],
    'farine_pois_chiche' => [9580, 'Farine de pois chiche'],
    'riz' => [9100, 'Riz blanc, cru'],
    'pois_chiche' => [20516, 'Pois chiche, sec'],
    'lentille_verte' => [20585, 'Lentille verte, sèche'],
    'haricot_blanc' => [20501, 'Haricot blanc, sec'],
    'feve_seche' => [20518, 'Fève, sèche'],
    'agneau' => [21504, 'Agneau, épaule crue'],
    'poulet_cuisse' => [36002, 'Poulet, cuisse, viande et peau crue'],
    'poulet_filet' => [36017, 'Poulet, filet sans peau cru'],
    'boeuf_hache' => [6254, 'Boeuf, steak haché 15% MG cru'],
    'sardine' => [26065, 'Sardine, crue'],
    'thon' => [26039, 'Thon, au naturel, appertisé, égoutté'],
    'oeuf' => [22000, 'Oeuf cru'],
    'oignon' => [20034, 'Oignon, cru'],
    'oignon_rouge' => [20238, 'Oignon rouge, cru'],
    'tomate' => [20385, 'Tomate sans précision, crue (aliment moyen)'],
    'concentre_tomate' => [20268, 'Tomate, double concentré, appertisé'],
    'carotte' => [20009, 'Carotte, crue'],
    'courgette' => [20020, 'Courgette, chair et peau, crue'],
    'navet' => [20064, 'Navet, pelé, cru'],
    'pomme_de_terre' => [4008, 'Pomme de terre, sans peau, crue'],
    'poivron_vert' => [20085, 'Poivron vert, cru'],
    'poivron_rouge' => [20087, 'Poivron rouge, cru'],
    'piment' => [20151, 'Piment, cru'],
    'ail' => [11000, 'Ail, cru'],
    'celeri' => [20023, 'Céleri branche, cru'],
    'coriandre' => [11094, 'Coriandre, fraiche'],
    'persil' => [11014, 'Persil, frais'],
    'menthe' => [11027, 'Menthe, fraîche'],
    'olive_verte' => [13033, 'Olive verte, en saumure, égouttée'],
    'citron' => [13009, 'Citron, chair sans peau, sans pépins, cru'],
    'champignon' => [20056, 'Champignon de Paris ou champignon de couche, cru'],
    'laitue' => [20031, 'Laitue, crue'],
    'concombre' => [20019, 'Concombre, chair et peau, cru'],
    'huile_olive' => [17270, "Huile d'olive vierge extra"],
    'huile_tournesol' => [17440, 'Huile de tournesol'],
    'beurre' => [16400, 'Beurre à 80% MG minimum, doux'],
    'beurre_concentre' => [16401, 'Huile de beurre ou beurre concentré'],
    'lait' => [19041, 'Lait demi-écrémé, UHT'],
    'lait_ribot' => [19805, 'Lait fermenté à boire ou lait ribot, nature, au lait entier'],
    'feuille_brick' => [51550, 'Feuille de brick ou khatfa, préemballée'],
    'levure' => [11045, 'Levure de boulanger déshydratée'],
    'levure_chimique' => [11046, 'Levure chimique ou poudre à lever'],
    'sel' => [11058, 'Sel blanc alimentaire, iodé, non fluoré (marin, ignigène ou gemme)'],
    'sucre' => [31016, 'Sucre blanc'],
    'miel' => [31008, 'Miel'],
    'datte' => [13011, 'Datte, chair et peau, sans noyau, sèche'],
    'amande' => [15041, 'Amande, émondée, sans sel ajouté'],
    'raisin_sec' => [13046, 'Raisin sec'],
    'cafe' => [18004, 'Café, non instantané, sans sucres ajoutés, prêt à boire'],
    'orange' => [13034, 'Orange, chair sans peau, sans pépins, crue'],
    'clementine' => [13024, 'Clémentine ou mandarine, chair sans peau, sans pépins, crue'],
    'pomme' => [13039, 'Pomme, chair et peau, crue'],
    'cumin' => [11042, 'Cumin, graine'],
    'paprika' => [11049, 'Paprika, poudre'],
    'cannelle' => [11025, 'Cannelle, poudre'],
    'poivre' => [11015, 'Poivre noir, poudre'],
    'curcuma' => [11089, 'Curcuma, poudre'],
    'carvi' => [11064, 'Carvi, graine'],
    'cayenne' => [11088, 'Poivre de Cayenne ou piment de Cayenne, poudre'],
    'harissa' => [11112, 'Harissa (sauce au piment), préemballée'],
    'curry' => [11005, 'Curry, poudre'],
    'vinaigre' => [11018, 'Vinaigre'],
];

// ----------------------------------------------------------------------
// 2. Ingrédients absents de Ciqual : alias => [nom de l'aliment personnalisé, alias de l'aliment Ciqual copié]
// ----------------------------------------------------------------------
const ALIMENTS_PERSONNALISES = [
    'smen' => ['Smen (beurre clarifié traditionnel)', 'beurre_concentre'],
    'ras_el_hanout' => ['Ras el hanout (mélange d\'épices)', 'curry'],
    'lben' => ['Lben (lait fermenté)', 'lait_ribot'],
    'vermicelle' => ['Vermicelle (cheveux d\'ange), sec, cru', 'pates_seches'],
    'tlitli' => ['Tlitli (pâtes en grains), sec, cru', 'pates_seches'],
    'berkoukes' => ['Berkoukes (plombs de pâte), sec, cru', 'pates_seches'],
    'rechta' => ['Rechta (nouilles fines), sèche, crue', 'pates_seches'],
    'rougag' => ['Rougag (galette fine séchée pour chakhchoukha)', 'pain_azyme'],
];

// ----------------------------------------------------------------------
// 3. Recettes : quantités en g (poids cru, partie comestible) pour la recette entière
// ----------------------------------------------------------------------
const RECETTES = [
    // ---------------- Soupes ----------------
    [
        'nom' => 'Chorba frik', 'categorie' => 'Soupe', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 75,
        'description' => 'Soupe de blé vert concassé à l\'agneau et à la tomate, incontournable du Ramadan.',
        'ingredients' => ['agneau' => 300, 'frik' => 120, 'tomate' => 300, 'concentre_tomate' => 30, 'oignon' => 150,
            'pois_chiche' => 60, 'celeri' => 30, 'coriandre' => 20, 'menthe' => 5, 'huile_olive' => 30, 'smen' => 10,
            'paprika' => 3, 'cannelle' => 1, 'poivre' => 1, 'sel' => 8],
        'etapes' => [
            'La veille, mettre les pois chiches à tremper dans de l\'eau froide.',
            'Couper l\'agneau en petits morceaux et hacher finement l\'oignon.',
            'Faire revenir la viande et l\'oignon dans l\'huile et le smen avec le paprika, la cannelle et le poivre.',
            'Ajouter les tomates râpées, le concentré de tomate et les pois chiches égouttés ; laisser mijoter 5 minutes.',
            'Couvrir d\'environ 2 litres d\'eau, saler et cuire 40 minutes à feu moyen.',
            'Rincer le frik, l\'ajouter en pluie avec le céleri haché et cuire encore 20 minutes en remuant.',
            'Ajouter la coriandre et la menthe ciselées en fin de cuisson et servir chaud.',
        ],
    ],
    [
        'nom' => 'Harira', 'categorie' => 'Soupe', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 90,
        'description' => 'Soupe épaisse aux lentilles, pois chiches et tomate, liée à la farine.',
        'ingredients' => ['agneau' => 200, 'lentille_verte' => 100, 'pois_chiche' => 80, 'tomate' => 400, 'concentre_tomate' => 30,
            'oignon' => 150, 'celeri' => 50, 'coriandre' => 20, 'persil' => 20, 'farine' => 40, 'vermicelle' => 50,
            'huile_olive' => 30, 'curcuma' => 2, 'poivre' => 1, 'sel' => 8, 'citron' => 30],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir la viande coupée en dés et l\'oignon haché dans l\'huile avec le curcuma et le poivre.',
            'Ajouter les tomates mixées, le concentré, le céleri, la moitié des herbes, les lentilles et les pois chiches.',
            'Couvrir de 2 litres d\'eau, saler et cuire 1 heure à feu doux.',
            'Délayer la farine dans un bol d\'eau froide et la verser en filet en remuant pour épaissir la soupe.',
            'Ajouter le vermicelle et cuire 10 minutes.',
            'Parsemer du reste des herbes et servir avec le jus de citron.',
        ],
    ],
    [
        'nom' => 'Chorba beida', 'categorie' => 'Soupe', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 60,
        'description' => 'Soupe blanche algéroise au poulet et au vermicelle, liée à l\'œuf et au citron.',
        'ingredients' => ['poulet_cuisse' => 400, 'oignon' => 150, 'pois_chiche' => 80, 'vermicelle' => 80, 'oeuf' => 50,
            'citron' => 30, 'beurre' => 20, 'cannelle' => 2, 'poivre' => 1, 'persil' => 15, 'sel' => 8],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir le poulet et l\'oignon râpé dans le beurre avec la cannelle et le poivre, sans coloration.',
            'Ajouter les pois chiches, couvrir de 2 litres d\'eau, saler et cuire 40 minutes.',
            'Retirer le poulet, l\'effilocher et le remettre dans la soupe.',
            'Ajouter le vermicelle et cuire 8 minutes.',
            'Hors du feu, battre l\'œuf avec le jus de citron et une louche de bouillon, puis verser dans la soupe en remuant.',
            'Parsemer de persil ciselé et servir aussitôt.',
        ],
    ],
    [
        'nom' => 'Chorba de légumes', 'categorie' => 'Soupe', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 50,
        'description' => 'Soupe familiale aux légumes de saison et au vermicelle.',
        'ingredients' => ['carotte' => 200, 'courgette' => 250, 'pomme_de_terre' => 300, 'navet' => 150, 'oignon' => 150,
            'tomate' => 250, 'celeri' => 50, 'vermicelle' => 60, 'coriandre' => 15, 'huile_olive' => 30, 'poivre' => 1, 'sel' => 8],
        'etapes' => [
            'Éplucher et couper tous les légumes en petits dés.',
            'Faire revenir l\'oignon dans l\'huile, puis ajouter les tomates râpées.',
            'Ajouter carottes, navet, pommes de terre et céleri, puis couvrir de 1,5 litre d\'eau.',
            'Saler, poivrer et cuire 25 minutes à feu moyen.',
            'Ajouter les courgettes et le vermicelle et cuire encore 10 minutes.',
            'Parsemer de coriandre ciselée avant de servir.',
        ],
    ],
    [
        'nom' => 'Lentilles (adès)', 'categorie' => 'Soupe', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 50,
        'description' => 'Lentilles mijotées en sauce rouge au cumin, servies en soupe épaisse.',
        'ingredients' => ['lentille_verte' => 300, 'oignon' => 150, 'ail' => 15, 'tomate' => 200, 'carotte' => 150,
            'pomme_de_terre' => 200, 'huile_olive' => 30, 'cumin' => 4, 'paprika' => 3, 'sel' => 8],
        'etapes' => [
            'Rincer les lentilles et les trier.',
            'Faire revenir l\'oignon et l\'ail hachés dans l\'huile avec le cumin et le paprika.',
            'Ajouter les tomates râpées et laisser réduire 5 minutes.',
            'Ajouter les lentilles, la carotte et la pomme de terre coupées en dés.',
            'Couvrir de 1,5 litre d\'eau, saler et cuire 35 minutes à feu doux.',
            'Servir chaud, éventuellement avec un filet de jus de citron.',
        ],
    ],

    // ---------------- Plats principaux ----------------
    [
        'nom' => 'Couscous aux légumes et à la viande', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 120,
        'description' => 'Le plat du vendredi : graine de semoule cuite à la vapeur, sauce aux légumes et à l\'agneau.',
        'ingredients' => ['graine_couscous' => 600, 'agneau' => 450, 'carotte' => 300, 'courgette' => 300, 'navet' => 250,
            'pois_chiche' => 120, 'oignon' => 200, 'tomate' => 200, 'concentre_tomate' => 30, 'beurre' => 30,
            'huile_olive' => 40, 'ras_el_hanout' => 5, 'poivre' => 2, 'sel' => 12],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir l\'agneau et l\'oignon dans l\'huile avec le ras el hanout, le poivre et le concentré de tomate.',
            'Ajouter les tomates, les pois chiches et 2 litres d\'eau ; saler et cuire 45 minutes.',
            'Mouiller la semoule d\'eau salée, l\'égrener et la cuire une première fois à la vapeur au-dessus de la sauce (20 minutes).',
            'Ajouter carottes et navets à la sauce ; arroser la semoule, l\'égrener et la remettre à la vapeur.',
            'Ajouter les courgettes 15 minutes avant la fin.',
            'Beurrer la semoule à la dernière sortie de vapeur et servir avec la viande, les légumes et la sauce.',
        ],
    ],
    [
        'nom' => 'Rechta', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 120,
        'description' => 'Nouilles fines cuites à la vapeur, sauce blanche au poulet et aux navets (spécialité algéroise).',
        'ingredients' => ['rechta' => 600, 'poulet_cuisse' => 600, 'navet' => 300, 'oignon' => 200, 'pois_chiche' => 100,
            'huile_olive' => 40, 'smen' => 20, 'cannelle' => 2, 'poivre' => 2, 'sel' => 10],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir le poulet et l\'oignon râpé dans l\'huile avec la cannelle et le poivre.',
            'Ajouter les pois chiches, couvrir de 2 litres d\'eau, saler et cuire 30 minutes.',
            'Ajouter les navets coupés en quartiers et cuire encore 20 minutes.',
            'Huiler légèrement la rechta et la cuire à la vapeur au-dessus de la sauce, en trois passages de 10 minutes.',
            'Entre chaque passage, arroser la rechta d\'un peu de bouillon et l\'aérer.',
            'Incorporer le smen à la rechta et servir arrosée de sauce, avec le poulet et les navets.',
        ],
    ],
    [
        'nom' => 'Chakhchoukha', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 120,
        'description' => 'Galette fine émiettée et arrosée d\'une sauce rouge épicée à l\'agneau (spécialité de l\'Est).',
        'ingredients' => ['rougag' => 500, 'agneau' => 500, 'tomate' => 300, 'concentre_tomate' => 40, 'oignon' => 200,
            'pois_chiche' => 100, 'piment' => 20, 'ail' => 10, 'huile_olive' => 50, 'smen' => 20,
            'ras_el_hanout' => 5, 'paprika' => 5, 'sel' => 10],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir l\'agneau, l\'oignon et l\'ail dans l\'huile avec le ras el hanout et le paprika.',
            'Ajouter le concentré, les tomates, le piment et les pois chiches, puis 1,5 litre d\'eau ; saler.',
            'Laisser mijoter 1 heure à feu doux.',
            'Émietter le rougag en petits morceaux et le passer 10 minutes à la vapeur au-dessus de la sauce.',
            'Mélanger le rougag avec le smen et une partie de la sauce.',
            'Servir dans un grand plat, garni de la viande et arrosé du reste de sauce.',
        ],
    ],
    [
        'nom' => 'Berkoukes', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 75,
        'description' => 'Gros plombs de pâte cuits dans une sauce rouge aux légumes et à la viande.',
        'ingredients' => ['berkoukes' => 500, 'agneau' => 400, 'carotte' => 200, 'courgette' => 200, 'pomme_de_terre' => 200,
            'tomate' => 300, 'concentre_tomate' => 30, 'oignon' => 150, 'pois_chiche' => 80, 'huile_olive' => 40,
            'paprika' => 4, 'sel' => 10],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir la viande et l\'oignon dans l\'huile avec le paprika et le concentré.',
            'Ajouter les tomates râpées, les pois chiches et 2 litres d\'eau ; saler et cuire 30 minutes.',
            'Ajouter les carottes et les pommes de terre en dés et cuire 10 minutes.',
            'Verser les berkoukes et les courgettes, puis cuire 20 minutes en remuant de temps en temps.',
            'Rectifier l\'assaisonnement et servir bien chaud.',
        ],
    ],
    [
        'nom' => 'Tlitli au poulet', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 75,
        'description' => 'Pâtes en grains cuites à la vapeur, sauce rouge au poulet et aux pois chiches, garnies d\'œufs durs.',
        'ingredients' => ['tlitli' => 500, 'poulet_cuisse' => 600, 'oignon' => 200, 'pois_chiche' => 80, 'tomate' => 200,
            'concentre_tomate' => 30, 'huile_olive' => 40, 'beurre' => 20, 'oeuf' => 100, 'cannelle' => 2, 'poivre' => 2, 'sel' => 10],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir le poulet et l\'oignon dans l\'huile avec la cannelle, le poivre et le concentré.',
            'Ajouter les tomates, les pois chiches et 1,5 litre d\'eau ; saler et cuire 35 minutes.',
            'Huiler le tlitli et le cuire 15 minutes à la vapeur au-dessus de la sauce.',
            'Verser le tlitli dans la sauce et laisser cuire 10 minutes à feu doux en remuant.',
            'Faire durcir les œufs 10 minutes dans l\'eau bouillante et les écaler.',
            'Servir le tlitli avec le beurre, le poulet et les œufs coupés en deux.',
        ],
    ],
    [
        'nom' => 'Dolma (légumes farcis)', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 90,
        'description' => 'Courgettes et poivrons farcis à la viande hachée et au riz, en sauce tomate.',
        'ingredients' => ['courgette' => 800, 'poivron_vert' => 300, 'boeuf_hache' => 400, 'riz' => 80, 'oignon' => 150,
            'oeuf' => 50, 'persil' => 20, 'tomate' => 300, 'concentre_tomate' => 30, 'huile_olive' => 40, 'ail' => 10,
            'cannelle' => 2, 'poivre' => 2, 'sel' => 10],
        'etapes' => [
            'Couper les courgettes en tronçons et les évider ; ôter le chapeau et les graines des poivrons.',
            'Mélanger la viande hachée, le riz rincé, la moitié de l\'oignon râpé, le persil, l\'œuf, la cannelle, le poivre et un peu de sel.',
            'Farcir les légumes avec ce mélange.',
            'Dans une cocotte, faire revenir le reste de l\'oignon et l\'ail dans l\'huile, ajouter les tomates et le concentré.',
            'Ranger les légumes farcis dans la sauce, ajouter 50 cl d\'eau et saler.',
            'Couvrir et cuire 50 minutes à feu doux.',
            'Servir les légumes nappés de sauce.',
        ],
    ],
    [
        'nom' => 'Tajine zitoune', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 75,
        'description' => 'Tajine de poulet aux olives vertes, carottes et champignons, sauce blanche citronnée.',
        'ingredients' => ['poulet_cuisse' => 700, 'olive_verte' => 250, 'carotte' => 300, 'champignon' => 200, 'oignon' => 150,
            'citron' => 40, 'huile_olive' => 40, 'farine' => 15, 'curcuma' => 2, 'poivre' => 2, 'sel' => 5],
        'etapes' => [
            'Dessaler les olives en les faisant bouillir 5 minutes dans de l\'eau, puis égoutter.',
            'Faire revenir le poulet et l\'oignon dans l\'huile avec le curcuma et le poivre.',
            'Ajouter les carottes en rondelles et 75 cl d\'eau ; saler légèrement et cuire 30 minutes.',
            'Ajouter les champignons et les olives et cuire 15 minutes.',
            'Délayer la farine dans un peu d\'eau froide et l\'incorporer à la sauce pour la lier.',
            'Ajouter le jus de citron, laisser frémir 2 minutes et servir.',
        ],
    ],
    [
        'nom' => 'Chtitha djaj', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 60,
        'description' => 'Poulet en sauce rouge relevée à l\'ail, au paprika et au carvi, avec des pois chiches.',
        'ingredients' => ['poulet_cuisse' => 800, 'pois_chiche' => 100, 'ail' => 25, 'concentre_tomate' => 40, 'tomate' => 200,
            'huile_olive' => 50, 'paprika' => 8, 'cayenne' => 2, 'carvi' => 3, 'sel' => 8],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Piler l\'ail avec le carvi, le paprika, le piment de Cayenne et le sel.',
            'Faire revenir le poulet dans l\'huile avec ce mélange d\'épices.',
            'Ajouter le concentré, les tomates râpées et les pois chiches.',
            'Couvrir de 75 cl d\'eau et cuire 40 minutes à feu doux, jusqu\'à ce que la sauce soit réduite.',
            'Servir chaud avec du pain.',
        ],
    ],
    [
        'nom' => 'Mtewem', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 90,
        'description' => 'Boulettes de viande hachée à l\'ail et viande d\'agneau, en sauce blanche aux pois chiches.',
        'ingredients' => ['boeuf_hache' => 500, 'agneau' => 300, 'pois_chiche' => 80, 'ail' => 30, 'oignon' => 150,
            'oeuf' => 50, 'persil' => 15, 'huile_olive' => 40, 'cannelle' => 2, 'poivre' => 3, 'sel' => 10],
        'etapes' => [
            'La veille, faire tremper les pois chiches.',
            'Faire revenir l\'agneau en morceaux et l\'oignon râpé dans l\'huile avec la cannelle et le poivre.',
            'Ajouter les pois chiches et 1 litre d\'eau ; saler et cuire 40 minutes.',
            'Mélanger la viande hachée avec l\'œuf, le persil, la moitié de l\'ail écrasé, du sel et du poivre.',
            'Former des boulettes de la taille d\'une noix.',
            'Plonger les boulettes et le reste de l\'ail dans la sauce et cuire 20 minutes.',
            'Servir la sauce bien réduite avec la viande et les boulettes.',
        ],
    ],
    [
        'nom' => 'Loubia (haricots blancs en sauce)', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 90,
        'description' => 'Haricots blancs mijotés en sauce tomate au cumin et au paprika.',
        'ingredients' => ['haricot_blanc' => 400, 'tomate' => 300, 'concentre_tomate' => 30, 'oignon' => 150, 'ail' => 15,
            'huile_olive' => 50, 'paprika' => 6, 'cumin' => 4, 'cayenne' => 1, 'sel' => 8],
        'etapes' => [
            'La veille, faire tremper les haricots dans de l\'eau froide.',
            'Égoutter les haricots et les cuire 30 minutes dans de l\'eau non salée.',
            'Faire revenir l\'oignon et l\'ail dans l\'huile avec le paprika, le cumin et le piment de Cayenne.',
            'Ajouter le concentré et les tomates râpées et laisser réduire 5 minutes.',
            'Ajouter les haricots égouttés et 75 cl d\'eau ; saler.',
            'Laisser mijoter 40 minutes, jusqu\'à ce que les haricots soient fondants et la sauce épaisse.',
        ],
    ],
    [
        'nom' => 'Dobara', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 60,
        'description' => 'Plat populaire de Biskra : pois chiches et fèves en sauce piquante au cumin et à l\'ail.',
        'ingredients' => ['pois_chiche' => 250, 'feve_seche' => 150, 'ail' => 20, 'cumin' => 6, 'paprika' => 5,
            'harissa' => 30, 'concentre_tomate' => 20, 'huile_olive' => 40, 'citron' => 30, 'sel' => 6],
        'etapes' => [
            'La veille, faire tremper les pois chiches et les fèves.',
            'Cuire les légumineuses égouttées 45 minutes dans de l\'eau, jusqu\'à ce qu\'elles soient tendres.',
            'Piler l\'ail avec le cumin, le paprika et le sel.',
            'Dans une marmite, faire revenir ce mélange dans l\'huile avec la harissa et le concentré.',
            'Ajouter les légumineuses et une louche de leur eau de cuisson ; laisser mijoter 10 minutes.',
            'Servir chaud avec un filet de jus de citron et un trait d\'huile d\'olive.',
        ],
    ],
    [
        'nom' => 'Sardines grillées', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 30,
        'description' => 'Sardines fraîches marinées à la chermoula puis grillées.',
        'ingredients' => ['sardine' => 600, 'ail' => 10, 'persil' => 20, 'cumin' => 3, 'paprika' => 3, 'citron' => 50,
            'huile_olive' => 30, 'sel' => 5],
        'etapes' => [
            'Vider et écailler les sardines, puis les rincer et les sécher.',
            'Préparer la chermoula : ail écrasé, persil haché, cumin, paprika, sel, jus de citron et huile.',
            'Enrober les sardines de chermoula et laisser mariner 15 minutes.',
            'Griller les sardines 3 à 4 minutes de chaque côté sur un gril bien chaud.',
            'Servir aussitôt avec des quartiers de citron et une salade.',
        ],
    ],
    [
        'nom' => 'Poulet rôti et légumes', 'categorie' => 'Plat principal', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 90,
        'description' => 'Poulet rôti au four avec pommes de terre, carottes et oignons, parfumé au cumin et au citron.',
        'ingredients' => ['poulet_cuisse' => 1000, 'pomme_de_terre' => 900, 'carotte' => 300, 'oignon' => 200, 'ail' => 20,
            'huile_olive' => 50, 'citron' => 40, 'paprika' => 4, 'cumin' => 3, 'poivre' => 2, 'sel' => 10],
        'etapes' => [
            'Préchauffer le four à 200 °C.',
            'Mélanger l\'huile, l\'ail écrasé, le jus de citron, le paprika, le cumin, le sel et le poivre.',
            'Enduire le poulet de ce mélange.',
            'Couper les pommes de terre, les carottes et les oignons en morceaux et les disposer dans un plat.',
            'Poser le poulet sur les légumes et ajouter un verre d\'eau.',
            'Enfourner 1 heure en arrosant régulièrement avec le jus de cuisson.',
            'Servir le poulet découpé avec les légumes.',
        ],
    ],

    // ---------------- Entrées, salades et accompagnements ----------------
    [
        'nom' => 'Salade méchouia', 'categorie' => 'Entrée / salade', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 45,
        'description' => 'Poivrons et tomates grillés, pelés et hachés, à l\'huile d\'olive, garnis d\'œuf dur.',
        'ingredients' => ['poivron_vert' => 400, 'tomate' => 400, 'piment' => 30, 'ail' => 10, 'huile_olive' => 30,
            'oeuf' => 100, 'carvi' => 2, 'sel' => 4],
        'etapes' => [
            'Griller les poivrons, les tomates et le piment sur la flamme ou au four jusqu\'à ce que la peau noircisse.',
            'Les laisser tiédir dans un sac fermé, puis les peler et les épépiner.',
            'Hacher grossièrement les légumes au couteau.',
            'Assaisonner avec l\'ail écrasé, le carvi, le sel et l\'huile d\'olive.',
            'Faire durcir les œufs 10 minutes, les écaler et les couper en quartiers.',
            'Servir la salade froide garnie des œufs.',
        ],
    ],
    [
        'nom' => 'Hmiss', 'categorie' => 'Entrée / salade', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 45,
        'description' => 'Salade de poivrons rouges et tomates grillés à l\'ail et à l\'huile d\'olive.',
        'ingredients' => ['poivron_rouge' => 400, 'tomate' => 400, 'piment' => 30, 'ail' => 10, 'huile_olive' => 30, 'sel' => 4],
        'etapes' => [
            'Griller les poivrons, les tomates et le piment jusqu\'à ce que la peau soit noircie.',
            'Les peler, retirer les graines et les couper en lanières.',
            'Faire revenir l\'ail dans l\'huile, ajouter les légumes et le sel.',
            'Laisser compoter 15 minutes à feu doux en remuant.',
            'Servir tiède ou froid.',
        ],
    ],
    [
        'nom' => 'Salade de crudités', 'categorie' => 'Entrée / salade', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 15,
        'description' => 'Laitue, tomate, concombre et carotte râpée, vinaigrette à l\'huile d\'olive.',
        'ingredients' => ['laitue' => 150, 'tomate' => 250, 'concombre' => 200, 'carotte' => 150, 'oignon_rouge' => 50,
            'olive_verte' => 40, 'persil' => 10, 'huile_olive' => 30, 'vinaigre' => 15, 'sel' => 3],
        'etapes' => [
            'Laver et essorer la laitue, puis la ciseler.',
            'Couper les tomates et le concombre en dés et râper la carotte.',
            'Émincer finement l\'oignon rouge.',
            'Préparer la vinaigrette avec l\'huile, le vinaigre et le sel.',
            'Mélanger les légumes, les olives et le persil, arroser de vinaigrette et servir frais.',
        ],
    ],
    [
        'nom' => 'Bourek à la viande', 'categorie' => 'Entrée / salade', 'origine' => 'traditionnelle', 'portions' => 6, 'temps' => 45,
        'description' => 'Feuilles de brick roulées, farcies à la viande hachée et au persil, frites (12 pièces).',
        'ingredients' => ['feuille_brick' => 200, 'boeuf_hache' => 300, 'oignon' => 150, 'persil' => 20, 'oeuf' => 50,
            'huile_tournesol' => 60, 'cannelle' => 1, 'poivre' => 1, 'sel' => 5],
        'etapes' => [
            'Faire revenir l\'oignon haché avec la viande, la cannelle, le sel et le poivre jusqu\'à évaporation du jus.',
            'Hors du feu, ajouter le persil ciselé et l\'œuf battu ; laisser tiédir.',
            'Couper chaque feuille de brick en deux et déposer une cuillerée de farce sur le bord.',
            'Rouler en cigare en rabattant les côtés ; coller l\'extrémité avec un peu d\'eau.',
            'Faire frire les bourek dans l\'huile chaude jusqu\'à ce qu\'ils soient dorés (l\'huile indiquée correspond à la part absorbée).',
            'Égoutter sur du papier absorbant et servir chaud avec du citron.',
        ],
    ],
    [
        'nom' => 'Garantita (karantika)', 'categorie' => 'Entrée / salade', 'origine' => 'traditionnelle', 'portions' => 8, 'temps' => 50,
        'description' => 'Flan de farine de pois chiche cuit au four, assaisonné de cumin et de harissa : l\'en-cas d\'Oran.',
        'ingredients' => ['farine_pois_chiche' => 250, 'huile_tournesol' => 60, 'oeuf' => 50, 'cumin' => 3, 'sel' => 5],
        'etapes' => [
            'Délayer la farine de pois chiche dans 1 litre d\'eau en fouettant pour éviter les grumeaux.',
            'Ajouter l\'huile, l\'œuf battu et le sel ; laisser reposer 15 minutes.',
            'Préchauffer le four à 220 °C et huiler un grand plat.',
            'Verser la préparation sur environ 2 cm d\'épaisseur.',
            'Badigeonner le dessus d\'œuf battu et cuire 35 minutes, jusqu\'à ce qu\'il soit doré.',
            'Découper en parts, saupoudrer de cumin et servir chaud.',
        ],
    ],

    // ---------------- Pains et galettes ----------------
    [
        'nom' => 'Kesra (matlouâ)', 'categorie' => 'Pain / galette', 'origine' => 'traditionnelle', 'portions' => 8, 'temps' => 90,
        'description' => 'Pain levé de semoule cuit au tajine ou à la poêle (une galette de 8 parts).',
        'ingredients' => ['semoule' => 400, 'farine' => 100, 'levure' => 8, 'huile_olive' => 20, 'sucre' => 5, 'sel' => 8],
        'etapes' => [
            'Délayer la levure et le sucre dans un peu d\'eau tiède.',
            'Mélanger la semoule, la farine et le sel, puis ajouter la levure et l\'huile.',
            'Pétrir 10 minutes en ajoutant environ 30 cl d\'eau tiède, jusqu\'à obtenir une pâte souple.',
            'Couvrir et laisser lever 45 minutes dans un endroit tiède.',
            'Aplatir la pâte en un disque d\'environ 2 cm d\'épaisseur et piquer la surface.',
            'Cuire sur un tajine ou une poêle épaisse à feu moyen, 10 minutes de chaque face.',
        ],
    ],
    [
        'nom' => 'Mhadjeb', 'categorie' => 'Pain / galette', 'origine' => 'traditionnelle', 'portions' => 8, 'temps' => 90,
        'description' => 'Crêpes feuilletées de semoule farcies à la sauce tomate-oignon (8 mhadjeb).',
        'ingredients' => ['semoule' => 400, 'farine' => 100, 'huile_tournesol' => 80, 'sel' => 6, 'tomate' => 500,
            'oignon' => 300, 'poivron_vert' => 150, 'piment' => 20, 'huile_olive' => 30, 'paprika' => 3, 'cumin' => 2],
        'etapes' => [
            'Préparer la farce : faire revenir l\'oignon, le poivron et le piment hachés dans l\'huile d\'olive.',
            'Ajouter les tomates râpées, le paprika, le cumin et un peu de sel ; laisser réduire 20 minutes.',
            'Mélanger la semoule, la farine et le sel, puis pétrir avec environ 30 cl d\'eau tiède jusqu\'à une pâte très souple.',
            'Diviser en 8 boules, les huiler et laisser reposer 15 minutes.',
            'Étaler chaque boule très finement avec les mains huilées, garnir de farce et replier en carré.',
            'Cuire sur une plaque chaude légèrement huilée, 3 minutes de chaque côté.',
        ],
    ],
    [
        'nom' => 'Msemen', 'categorie' => 'Pain / galette', 'origine' => 'traditionnelle', 'portions' => 8, 'temps' => 60,
        'description' => 'Crêpes feuilletées carrées, servies au petit-déjeuner ou au goûter (8 msemen).',
        'ingredients' => ['farine' => 300, 'semoule' => 200, 'huile_tournesol' => 60, 'beurre' => 40, 'sel' => 6, 'sucre' => 5, 'levure' => 3],
        'etapes' => [
            'Mélanger la farine, la semoule, le sel, le sucre et la levure.',
            'Pétrir 10 minutes avec environ 30 cl d\'eau tiède jusqu\'à une pâte lisse et élastique.',
            'Former 8 boules, les huiler et laisser reposer 15 minutes.',
            'Étaler chaque boule très finement, la parsemer de beurre fondu et d\'un peu de semoule, puis la plier en carré.',
            'Aplatir légèrement le carré à la main.',
            'Cuire sur une poêle chaude huilée, 3 minutes de chaque côté jusqu\'à coloration.',
        ],
    ],
    [
        'nom' => 'Baghrir', 'categorie' => 'Pain / galette', 'origine' => 'traditionnelle', 'portions' => 8, 'temps' => 60,
        'description' => 'Crêpes mille trous à la semoule, nappées de beurre et de miel (16 baghrir).',
        'ingredients' => ['semoule' => 400, 'farine' => 100, 'levure' => 10, 'levure_chimique' => 10, 'sucre' => 10, 'sel' => 5,
            'beurre' => 40, 'miel' => 80],
        'etapes' => [
            'Mixer la semoule, la farine, le sucre, le sel et la levure de boulanger avec 75 cl d\'eau tiède.',
            'Laisser reposer la pâte 30 minutes : elle doit mousser.',
            'Ajouter la levure chimique et mélanger délicatement.',
            'Verser une petite louche de pâte dans une poêle chaude non graissée.',
            'Cuire d\'un seul côté jusqu\'à ce que la surface soit couverte de trous et sèche (2 minutes).',
            'Faire fondre le beurre avec le miel et en napper les baghrir au moment de servir.',
        ],
    ],

    // ---------------- Petit-déjeuner et collations ----------------
    [
        'nom' => 'Lben et dattes', 'categorie' => 'Collation', 'origine' => 'traditionnelle', 'portions' => 1, 'temps' => 2,
        'description' => 'Un verre de lben frais et quelques dattes : la collation traditionnelle.',
        'ingredients' => ['lben' => 250, 'datte' => 50],
        'etapes' => [
            'Servir le lben bien frais dans un verre.',
            'Accompagner de 5 dattes dénoyautées.',
        ],
    ],
    [
        // Phase 8D : la seule recette de la bibliothèque qui contient des fruits à coque
        // (sert à montrer l'avertissement d'allergie, RG27, avec la patiente Lina).
        'nom' => 'Collation dattes, lben et amandes', 'categorie' => 'Collation', 'origine' => 'traditionnelle', 'portions' => 1, 'temps' => 2,
        'description' => 'Collation énergétique pour les sportifs : lben, dattes et une petite poignée d\'amandes.',
        'ingredients' => ['lben' => 200, 'datte' => 40, 'amande' => 20],
        'etapes' => [
            'Servir le lben bien frais dans un bol.',
            'Ajouter 4 dattes dénoyautées coupées en morceaux et une quinzaine d\'amandes émondées.',
        ],
    ],
    [
        'nom' => 'Café au lait et kesra', 'categorie' => 'Petit-déjeuner', 'origine' => 'traditionnelle', 'portions' => 1, 'temps' => 5,
        'description' => 'Petit-déjeuner classique : café au lait sucré et une part de kesra (1/8 de la recette Kesra).',
        'ingredients' => ['cafe' => 100, 'lait' => 150, 'sucre' => 10, 'semoule' => 50, 'farine' => 12, 'huile_olive' => 3, 'sel' => 1],
        'etapes' => [
            'Préparer un café et faire chauffer le lait.',
            'Mélanger le café et le lait chaud dans un grand bol et sucrer.',
            'Servir avec une part de kesra (les ingrédients indiqués correspondent à 1/8 de la recette « Kesra (matlouâ) »).',
        ],
    ],
    [
        'nom' => 'Mesfouf', 'categorie' => 'Petit-déjeuner', 'origine' => 'traditionnelle', 'portions' => 4, 'temps' => 45,
        'description' => 'Couscous sucré aux raisins secs et au beurre, servi avec un verre de lait.',
        'ingredients' => ['graine_couscous' => 300, 'raisin_sec' => 60, 'beurre' => 40, 'sucre' => 30, 'lait' => 400, 'cannelle' => 1],
        'etapes' => [
            'Mouiller la semoule d\'eau légèrement salée et l\'égrener.',
            'La cuire 20 minutes à la vapeur, l\'arroser d\'eau, l\'égrener et la remettre 15 minutes à la vapeur.',
            'Faire gonfler les raisins secs 5 minutes dans de l\'eau chaude.',
            'Incorporer le beurre à la semoule chaude, puis les raisins égouttés.',
            'Saupoudrer de sucre et de cannelle.',
            'Servir avec un verre de lait.',
        ],
    ],
    [
        'nom' => 'Fruits de saison', 'categorie' => 'Collation', 'origine' => 'traditionnelle', 'portions' => 1, 'temps' => 5,
        'description' => 'Assiette de fruits d\'hiver : orange, clémentine et pomme.',
        'ingredients' => ['orange' => 130, 'clementine' => 100, 'pomme' => 100],
        'etapes' => [
            'Laver la pomme.',
            'Éplucher l\'orange et la clémentine et les séparer en quartiers.',
            'Couper la pomme en lamelles et disposer les fruits sur une assiette.',
        ],
    ],

    // ---------------- Plats modernes de référence ----------------
    [
        'nom' => 'Omelette aux légumes', 'categorie' => 'Plat principal', 'origine' => 'moderne', 'portions' => 2, 'temps' => 20,
        'description' => 'Omelette de 6 œufs aux poivrons, tomate et oignon.',
        'ingredients' => ['oeuf' => 300, 'poivron_vert' => 100, 'tomate' => 100, 'oignon' => 80, 'huile_olive' => 15,
            'persil' => 10, 'sel' => 2, 'poivre' => 1],
        'etapes' => [
            'Émincer l\'oignon et le poivron, couper la tomate en dés.',
            'Faire revenir l\'oignon et le poivron 5 minutes dans l\'huile, puis ajouter la tomate.',
            'Battre les œufs avec le sel, le poivre et le persil ciselé.',
            'Verser les œufs sur les légumes et cuire à feu doux 6 à 8 minutes.',
            'Plier l\'omelette en deux et servir aussitôt.',
        ],
    ],
    [
        'nom' => 'Salade composée au thon', 'categorie' => 'Entrée / salade', 'origine' => 'moderne', 'portions' => 2, 'temps' => 25,
        'description' => 'Salade complète : thon au naturel, pommes de terre, œuf dur, tomate et olives.',
        'ingredients' => ['thon' => 140, 'pomme_de_terre' => 200, 'oeuf' => 100, 'laitue' => 80, 'tomate' => 150,
            'olive_verte' => 30, 'oignon_rouge' => 30, 'huile_olive' => 20, 'vinaigre' => 10, 'sel' => 2],
        'etapes' => [
            'Cuire les pommes de terre 20 minutes à l\'eau, les laisser refroidir et les couper en dés.',
            'Faire durcir les œufs 10 minutes, les écaler et les couper en quartiers.',
            'Disposer la laitue, les tomates en dés, les pommes de terre et l\'oignon émincé.',
            'Ajouter le thon émietté, les olives et les œufs.',
            'Arroser d\'une vinaigrette (huile, vinaigre, sel) au moment de servir.',
        ],
    ],
    [
        'nom' => 'Riz et poulet grillé', 'categorie' => 'Plat principal', 'origine' => 'moderne', 'portions' => 2, 'temps' => 40,
        'description' => 'Blanc de poulet grillé au paprika et au citron, riz blanc et légumes sautés.',
        'ingredients' => ['riz' => 150, 'poulet_filet' => 300, 'poivron_vert' => 100, 'courgette' => 150, 'huile_olive' => 20,
            'citron' => 20, 'paprika' => 2, 'sel' => 3, 'poivre' => 1],
        'etapes' => [
            'Mariner le poulet 15 minutes avec la moitié de l\'huile, le jus de citron, le paprika, le sel et le poivre.',
            'Cuire le riz 15 minutes dans de l\'eau bouillante salée, puis l\'égoutter.',
            'Faire sauter le poivron et la courgette en dés dans le reste de l\'huile.',
            'Griller le poulet 5 à 6 minutes de chaque côté.',
            'Servir le poulet tranché avec le riz et les légumes.',
        ],
    ],
];

/** Fourchettes d'énergie par portion (kcal) au-delà desquelles une recette est signalée. */
const FOURCHETTES = [
    'Soupe' => [100, 450],
    'Plat principal' => [350, 950],
    'Entrée / salade' => [40, 350],
    'Pain / galette' => [100, 450],
    'Petit-déjeuner' => [100, 500],
    'Collation' => [100, 500],
];

function afficher(string $texte = ''): void
{
    echo $texte, "\n";
}

function arreter(string $message): void
{
    fwrite(STDERR, "ERREUR : $message\nAucune recette n'a été enregistrée (transaction annulée).\n");
    exit(1);
}

// ======================================================================
// Exécution
// ======================================================================

$chef = NutritionnisteChef::trouverPremier();
if ($chef === null) {
    fwrite(STDERR, "ERREUR : aucun compte chef. Lancez d'abord database/installer.php.\n");
    exit(1);
}

$db = Database::getConnexion();
$db->beginTransaction();
try {
    // 1. Aliments Ciqual : vérification code + nom exact
    $aliments = [];
    foreach (ALIMENTS_CIQUAL as $alias => [$code, $nomAttendu]) {
        $aliment = Aliment::trouverParCodeCiqual($code);
        if ($aliment === null) {
            arreter("aliment Ciqual $code « $nomAttendu » introuvable. La table Ciqual a-t-elle été importée ?");
        }
        if ($aliment->getNom() !== $nomAttendu) {
            arreter("le code Ciqual $code correspond à « {$aliment->getNom()} » et non à « $nomAttendu ».");
        }
        $aliments[$alias] = $aliment;
    }
    afficher(count($aliments) . ' aliments Ciqual vérifiés (code et nom).');

    // 2. Aliments personnalisés : valeurs COPIÉES de l'aliment Ciqual le plus proche
    afficher();
    afficher('Aliments personnalisés (ingrédients absents de Ciqual) :');
    foreach (ALIMENTS_PERSONNALISES as $alias => [$nom, $aliasSource]) {
        $source = $aliments[$aliasSource];
        $aliment = Aliment::trouverPersonnaliseParNom($nom) ?? new Aliment();
        if ($aliment->getId() === null) {
            $aliment->setCreePar($chef->getId());
        }
        $aliment->setNom($nom);
        $aliment->setCategorieId($source->getCategorieId());
        $aliment->setUnite($source->getUnite());
        $aliment->setRemarque('Valeurs reprises de : ' . $source->getNom() . ' (Ciqual 2025, code '
            . $source->getCodeCiqual() . ') — approximation.');
        foreach ($source->getValeurs() as $code => $valeur) {
            $aliment->setValeur($code, $valeur);
        }
        $aliment->enregistrer();
        $aliments[$alias] = $aliment;
        afficher("  - $nom ← {$source->getNom()} (code {$source->getCodeCiqual()})");
    }

    // 3. Recettes (mise à jour si le nom existe déjà)
    $creees = 0;
    $misesAJour = 0;
    foreach (RECETTES as $definition) {
        $categorie = CategorieRecette::trouverParNom($definition['categorie']);
        if ($categorie === null) {
            arreter("catégorie de recette « {$definition['categorie']} » introuvable (relancer installer.php ?).");
        }
        $recette = Recette::trouverParNom($definition['nom']);
        if ($recette === null) {
            $recette = new Recette();
            $recette->setAuteurId($chef->getId());
            $creees++;
        } else {
            $misesAJour++;
        }
        $recette->setNom($definition['nom']);
        $recette->setCategorieId($categorie->getId());
        $recette->setOrigine($definition['origine']);
        $recette->setNbPortions($definition['portions']);
        $recette->setTempsPreparation($definition['temps']);
        $recette->setDescription($definition['description']);
        $recette->setInstructions(implode("\n", $definition['etapes']));
        $ingredients = [];
        foreach ($definition['ingredients'] as $alias => $quantite) {
            if (!isset($aliments[$alias])) {
                arreter("ingrédient « $alias » de la recette « {$definition['nom']} » non défini.");
            }
            $ingredients[] = new Ingredient($aliments[$alias], (float) $quantite, count($ingredients) + 1);
        }
        $recette->setIngredients($ingredients);
        $recette->enregistrer();
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    arreter($e->getMessage());
}

afficher();
afficher("Recettes : $creees créée(s), $misesAJour mise(s) à jour.");

// 4. Rapport de vraisemblance : apports par portion
afficher();
afficher('=== Rapport : apports par portion (kcal, g) — « ! » = hors de la fourchette attendue, « * » = estimation incomplète ===');
afficher(sprintf('%-2s %-40s %-16s %8s %7s %7s %7s  %s', '', 'Recette', 'Catégorie', 'Énergie', 'Prot.', 'Gluc.', 'Lip.', 'Fourchette'));
$aVerifier = 0;
foreach (RECETTES as $definition) {
    $recette = Recette::trouverParNom($definition['nom']);
    $p = $recette->calculerApportsParPortion();
    [$min, $max] = FOURCHETTES[$definition['categorie']];
    $energie = $p->get('energie') ?? 0.0;
    $horsFourchette = $energie < $min || $energie > $max;
    $aVerifier += $horsFourchette ? 1 : 0;
    $incomplet = !$p->estComplet('energie') || !$p->estComplet('proteines') || !$p->estComplet('glucides') || !$p->estComplet('lipides');
    afficher(sprintf('%-2s %-40s %-16s %8s %7s %7s %7s  %d–%d%s',
        $horsFourchette ? '!' : '',
        mb_strimwidth($definition['nom'], 0, 40, '…') . str_repeat(' ', max(0, 40 - mb_strlen(mb_strimwidth($definition['nom'], 0, 40, '…')))),
        $definition['categorie'] . str_repeat(' ', max(0, 16 - mb_strlen($definition['categorie']))),
        Format::nombre($energie, 0) . ($incomplet ? '*' : ''),
        Format::nombre($p->get('proteines'), 1),
        Format::nombre($p->get('glucides'), 1),
        Format::nombre($p->get('lipides'), 1),
        $min, $max, $horsFourchette ? '  ← à vérifier' : ''));
}
afficher();
afficher(count(RECETTES) . " recettes, $aVerifier à vérifier.");
