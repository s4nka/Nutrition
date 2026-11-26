<?php
/**
 * Illustration originale (phase 8E) : une assiette de couscous vue de dessus, entourée d'éléments
 * qui flottent doucement (feuille de menthe, tranche de citron, épi de blé, verre de thé, olives).
 * SVG en ligne, aucune image externe. Décorative : aria-hidden, le sens est porté par le texte.
 * Chaque groupe .flotte-N est animé en CSS (app.css §19, transform seulement).
 */
?>
<svg class="illustration-hero" viewBox="0 0 480 480" aria-hidden="true" focusable="false">
    <defs>
        <radialGradient id="ilSemoule" cx="45%" cy="40%" r="65%">
            <stop offset="0" stop-color="#FBE3A8"/>
            <stop offset=".7" stop-color="#F1C06A"/>
            <stop offset="1" stop-color="#E4A647"/>
        </radialGradient>
        <linearGradient id="ilThe" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#E9A84A"/>
            <stop offset="1" stop-color="#B86B1E"/>
        </linearGradient>
    </defs>

    <!-- Ombre portée et assiette -->
    <ellipse cx="244" cy="272" rx="170" ry="164" fill="#1F5E45" opacity=".08"/>
    <g class="assiette">
        <circle cx="240" cy="250" r="168" fill="#FFFFFF"/>
        <circle cx="240" cy="250" r="150" fill="none" stroke="#E7F3EC" stroke-width="16"/>
        <circle cx="240" cy="250" r="112" fill="url(#ilSemoule)"/>
        <!-- Grains de semoule -->
        <g fill="#E0A042" opacity=".55">
            <circle cx="196" cy="214" r="3"/><circle cx="214" cy="300" r="3"/><circle cx="282" cy="306" r="3"/>
            <circle cx="300" cy="226" r="3"/><circle cx="168" cy="262" r="3"/><circle cx="252" cy="180" r="3"/>
            <circle cx="232" cy="328" r="2.5"/><circle cx="318" cy="268" r="2.5"/><circle cx="180" cy="300" r="2.5"/>
        </g>
        <!-- Viande -->
        <rect x="216" y="222" width="52" height="44" rx="14" fill="#A8573A"/>
        <rect x="224" y="230" width="20" height="10" rx="5" fill="#C9785A" opacity=".7"/>
        <!-- Carottes -->
        <g>
            <circle cx="186" cy="232" r="18" fill="#F08A3C"/><circle cx="186" cy="232" r="9" fill="none" stroke="#F8B57E" stroke-width="3"/>
            <circle cx="292" cy="290" r="18" fill="#F08A3C"/><circle cx="292" cy="290" r="9" fill="none" stroke="#F8B57E" stroke-width="3"/>
        </g>
        <!-- Courgettes -->
        <g>
            <circle cx="290" cy="208" r="17" fill="#5FA052"/><circle cx="290" cy="208" r="11" fill="#DCEFC4"/>
            <circle cx="200" cy="292" r="17" fill="#5FA052"/><circle cx="200" cy="292" r="11" fill="#DCEFC4"/>
        </g>
        <!-- Pois chiches -->
        <g fill="#EBCB8F" stroke="#D3A35C" stroke-width="2">
            <circle cx="248" cy="290" r="8"/><circle cx="264" cy="300" r="8"/><circle cx="318" cy="246" r="8"/>
            <circle cx="166" cy="266" r="8"/><circle cx="236" cy="196" r="8"/>
        </g>
        <!-- Menthe -->
        <path d="M262 190c10-16 28-20 40-14-6 14-22 22-40 14z" fill="#2E7D5B"/>
        <path d="M264 189c10-6 20-9 34-12" fill="none" stroke="#A9D8BE" stroke-width="2" stroke-linecap="round"/>
    </g>

    <!-- Éléments flottants -->
    <g class="flotte flotte-1">
        <path d="M58 118c4-36 36-58 74-54-4 38-36 60-74 54z" fill="#3FA273"/>
        <path d="M62 116c20-18 40-32 66-48" fill="none" stroke="#C9EBD7" stroke-width="3" stroke-linecap="round"/>
    </g>
    <g class="flotte flotte-2">
        <circle cx="410" cy="96" r="38" fill="#FCE38A"/>
        <circle cx="410" cy="96" r="30" fill="#FFF3C4"/>
        <g stroke="#F2C94C" stroke-width="3" stroke-linecap="round">
            <line x1="410" y1="70" x2="410" y2="122"/><line x1="384" y1="96" x2="436" y2="96"/>
            <line x1="392" y1="78" x2="428" y2="114"/><line x1="428" y1="78" x2="392" y2="114"/>
        </g>
    </g>
    <g class="flotte flotte-3">
        <path d="M424 300c0 40-6 78-14 110" fill="none" stroke="#C99A45" stroke-width="4" stroke-linecap="round"/>
        <g fill="#E8B75A">
            <ellipse cx="414" cy="316" rx="9" ry="16" transform="rotate(-24 414 316)"/>
            <ellipse cx="434" cy="316" rx="9" ry="16" transform="rotate(24 434 316)"/>
            <ellipse cx="412" cy="342" rx="9" ry="16" transform="rotate(-24 412 342)"/>
            <ellipse cx="432" cy="342" rx="9" ry="16" transform="rotate(24 432 342)"/>
            <ellipse cx="410" cy="368" rx="9" ry="16" transform="rotate(-24 410 368)"/>
            <ellipse cx="428" cy="368" rx="9" ry="16" transform="rotate(24 428 368)"/>
            <ellipse cx="424" cy="292" rx="8" ry="15"/>
        </g>
    </g>
    <g class="flotte flotte-4">
        <path d="M48 342h56l-8 82a10 10 0 0 1-10 9H66a10 10 0 0 1-10-9z" fill="#FFFFFF" opacity=".9" stroke="#CFE3D8" stroke-width="3"/>
        <path d="M53 372h46l-5 50a8 8 0 0 1-8 7H66a8 8 0 0 1-8-7z" fill="url(#ilThe)"/>
        <path d="M80 340c-2-16 8-26 22-28-1 14-10 24-22 28z" fill="#3FA273"/>
    </g>
    <g class="flotte flotte-5">
        <ellipse cx="128" cy="438" rx="14" ry="10" fill="#4B6B3A"/>
        <ellipse cx="156" cy="448" rx="14" ry="10" fill="#6E8F4E"/>
        <path d="M120 430c12-8 30-8 44 4" fill="none" stroke="#6E8F4E" stroke-width="3" stroke-linecap="round"/>
    </g>
</svg>
