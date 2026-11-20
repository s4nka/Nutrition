#!/usr/bin/env bash
# ------------------------------------------------------------
# Rendu des diagrammes PlantUML en PNG et SVG via l'API kroki.io
# (utilisé car aucun plantuml.jar n'est installé localement).
# Usage (Git Bash) : bash docs/uml/rendu.sh [fichier.puml ...]
# Sans argument : rend tous les fichiers .puml du dossier.
# ------------------------------------------------------------
cd "$(dirname "$0")" || exit 1
mkdir -p images

fichiers=("$@")
if [ ${#fichiers[@]} -eq 0 ]; then
    fichiers=(*.puml)
fi

erreurs=0
for f in "${fichiers[@]}"; do
    nom="${f%.puml}"
    for format in png svg; do
        code=$(curl -s -o "images/$nom.$format" -w "%{http_code}" \
            -X POST -H "Content-Type: text/plain; charset=utf-8" \
            --data-binary "@$f" "https://kroki.io/plantuml/$format")
        if [ "$code" != "200" ]; then
            echo "ÉCHEC $f ($format) : HTTP $code"
            cat "images/$nom.$format"; echo
            rm -f "images/$nom.$format"
            erreurs=$((erreurs + 1))
        else
            echo "OK    images/$nom.$format"
        fi
    done
done
exit $erreurs
