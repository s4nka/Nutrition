<?php
/**
 * Illustrations originales des états vides (phase 8E) : petits dessins SVG en aplats arrondis,
 * aux couleurs de la charte, qui flottent doucement (classe .flotte, app.css §19.6).
 * Décoratives (aria-hidden) : le message de l'état vide est toujours écrit en texte à côté.
 *
 * Variable : $illustration = 'assiette' | 'tajine' | 'calendrier' | 'enveloppe' | 'loupe'
 *            | 'panier' | 'personnes' | 'feuille' | 'the' (par défaut : 'assiette').
 */
$illustration = $illustration ?? 'assiette';
?>
<svg class="illustration-vide" viewBox="0 0 140 140" aria-hidden="true" focusable="false">
    <!-- Ombre et halo communs -->
    <ellipse cx="70" cy="124" rx="40" ry="6" fill="#1F5E45" opacity=".1"/>
    <circle cx="70" cy="66" r="54" fill="#E7F3EC" opacity=".8"/>
    <?php if ($illustration === 'tajine'): ?>
        <g class="flotte">
            <ellipse cx="70" cy="98" rx="46" ry="10" fill="#C9785A"/>
            <path d="M30 96c0-26 18-52 40-60 22 8 40 34 40 60z" fill="#E07A5F"/>
            <path d="M44 96c0-18 12-38 26-46" fill="none" stroke="#F2A28B" stroke-width="5" stroke-linecap="round"/>
            <circle cx="70" cy="33" r="7" fill="#A8573A"/>
        </g>
        <g class="flotte flotte-2">
            <path d="M104 40c2-12 12-18 24-16-2 12-12 18-24 16z" fill="#3FA273"/>
        </g>
    <?php elseif ($illustration === 'calendrier'): ?>
        <g class="flotte">
            <rect x="32" y="34" width="76" height="70" rx="14" fill="#FFFFFF" stroke="#CFE3D8" stroke-width="3"/>
            <rect x="32" y="34" width="76" height="20" rx="10" fill="#2E7D5B"/>
            <rect x="46" y="26" width="6" height="16" rx="3" fill="#1F5E45"/>
            <rect x="88" y="26" width="6" height="16" rx="3" fill="#1F5E45"/>
            <g fill="#E7F3EC"><rect x="44" y="64" width="12" height="10" rx="3"/><rect x="64" y="64" width="12" height="10" rx="3"/><rect x="44" y="82" width="12" height="10" rx="3"/><rect x="64" y="82" width="12" height="10" rx="3"/></g>
            <rect x="84" y="64" width="12" height="10" rx="3" fill="#F6C66B"/>
        </g>
        <g class="flotte flotte-2">
            <circle cx="112" cy="96" r="14" fill="#E8A33D"/>
            <path d="M106 96l4 4 8-8" fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        </g>
    <?php elseif ($illustration === 'enveloppe'): ?>
        <g class="flotte">
            <rect x="28" y="44" width="84" height="58" rx="12" fill="#FFFFFF" stroke="#CFE3D8" stroke-width="3"/>
            <path d="M32 50l38 28 38-28" fill="none" stroke="#2E7D5B" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
        </g>
        <g class="flotte flotte-2">
            <path d="M104 30c6-8 18-6 18 4 0 10-18 18-18 18s-18-8-18-18c0-10 12-12 18-4z" fill="#E8A33D"/>
        </g>
    <?php elseif ($illustration === 'loupe'): ?>
        <g class="flotte">
            <circle cx="62" cy="60" r="28" fill="#FFFFFF" stroke="#2E7D5B" stroke-width="7"/>
            <path d="M52 52a14 14 0 0 1 14-6" fill="none" stroke="#8FD3AE" stroke-width="4" stroke-linecap="round"/>
            <rect x="82" y="80" width="12" height="32" rx="6" fill="#1F5E45" transform="rotate(-45 88 96)"/>
        </g>
        <g class="flotte flotte-2">
            <circle cx="112" cy="34" r="8" fill="#F6C66B"/>
            <circle cx="28" cy="96" r="6" fill="#E07A5F"/>
        </g>
    <?php elseif ($illustration === 'panier'): ?>
        <g class="flotte flotte-2">
            <circle cx="56" cy="46" r="13" fill="#E07A5F"/>
            <path d="M84 30c4 8 2 18-6 24-4-8-2-18 6-24z" fill="#3FA273"/>
            <circle cx="82" cy="50" r="11" fill="#F6C66B"/>
        </g>
        <g class="flotte">
            <path d="M26 58h88l-10 44a10 10 0 0 1-10 8H46a10 10 0 0 1-10-8z" fill="#E8A33D"/>
            <g stroke="#B8781F" stroke-width="3" stroke-linecap="round"><line x1="52" y1="70" x2="54" y2="98"/><line x1="70" y1="70" x2="70" y2="98"/><line x1="88" y1="70" x2="86" y2="98"/></g>
            <rect x="22" y="54" width="96" height="10" rx="5" fill="#C98420"/>
        </g>
    <?php elseif ($illustration === 'personnes'): ?>
        <g class="flotte">
            <circle cx="56" cy="50" r="16" fill="#F6C66B"/>
            <path d="M26 102c0-18 14-30 30-30s30 12 30 30z" fill="#2E7D5B"/>
        </g>
        <g class="flotte flotte-2">
            <circle cx="92" cy="58" r="13" fill="#E07A5F"/>
            <path d="M70 104c0-14 10-24 22-24s22 10 22 24z" fill="#6C7BD0"/>
        </g>
    <?php elseif ($illustration === 'feuille'): ?>
        <g class="flotte">
            <path d="M34 96c4-40 34-64 76-60-4 42-34 66-76 60z" fill="#3FA273"/>
            <path d="M38 94c22-20 44-36 68-54" fill="none" stroke="#C9EBD7" stroke-width="4" stroke-linecap="round"/>
        </g>
        <g class="flotte flotte-2">
            <circle cx="40" cy="40" r="10" fill="#F6C66B"/>
        </g>
    <?php elseif ($illustration === 'the'): ?>
        <g class="flotte">
            <path d="M46 48h48l-6 54a10 10 0 0 1-10 9H62a10 10 0 0 1-10-9z" fill="#FFFFFF" stroke="#CFE3D8" stroke-width="3"/>
            <path d="M50 66h40l-4 36a8 8 0 0 1-8 7H62a8 8 0 0 1-8-7z" fill="#E8A33D"/>
            <path d="M74 46c-2-14 6-22 18-24-1 12-8 20-18 24z" fill="#3FA273"/>
        </g>
        <g class="flotte flotte-2">
            <path d="M58 34c-4-6 4-10 0-16M70 34c-4-6 4-10 0-16" fill="none" stroke="#8FB9A6" stroke-width="3" stroke-linecap="round"/>
        </g>
    <?php else: ?>
        <g class="flotte">
            <circle cx="70" cy="72" r="38" fill="#FFFFFF" stroke="#CFE3D8" stroke-width="3"/>
            <circle cx="70" cy="72" r="26" fill="#FBE3A8"/>
            <circle cx="62" cy="66" r="6" fill="#F08A3C"/>
            <circle cx="78" cy="78" r="6" fill="#5FA052"/>
            <circle cx="76" cy="62" r="4" fill="#EBCB8F"/>
        </g>
        <g class="flotte flotte-2">
            <rect x="18" y="44" width="6" height="56" rx="3" fill="#8FB9A6"/>
            <rect x="116" y="44" width="6" height="56" rx="3" fill="#8FB9A6"/>
            <path d="M100 30c4-10 14-14 24-10-4 10-14 14-24 10z" fill="#3FA273"/>
        </g>
    <?php endif; ?>
</svg>
