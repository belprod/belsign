#!/usr/bin/env bash
#
# Publie la version courante (fichier VERSION) sur GitHub.
#
#   bash scripts/publier-version.sh
#
# Prerequis : tout est commite sur main et la commande gh est connectee
# (gh auth status). Construit l'archive, cree le tag vX.Y.Z puis - apres
# confirmation - pousse le depot et cree la version GitHub avec l'archive,
# son empreinte et les notes extraites du changelog.

set -euo pipefail

cd "$(dirname "$0")/.."

VERSION="$(tr -d '[:space:]' < VERSION)"
TAG="v${VERSION}"
ZIP="dist/belsign-${VERSION}.zip"

[ "$(git branch --show-current)" = "main" ] || { echo "Passez sur la branche main." >&2; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Des modifications ne sont pas commitees." >&2; exit 1; }

if git rev-parse "${TAG}" >/dev/null 2>&1; then
    echo "Le tag ${TAG} existe deja. Incrementez VERSION." >&2
    exit 1
fi

bash scripts/build-dist.sh

# Notes de version : la section du changelog correspondant a cette version.
NOTES="$(mktemp)"
awk -v v="${VERSION}" '
    $0 ~ "^## \\[" v "\\]" { found = 1; next }
    found && /^## \[/ { exit }
    found { print }
' CHANGELOG.md > "${NOTES}"

if [ ! -s "${NOTES}" ]; then
    echo "Aucune section [${VERSION}] dans CHANGELOG.md." >&2
    exit 1
fi

{
    echo
    echo "---"
    echo
    echo "**Installation** : téléchargez \`belsign-${VERSION}.zip\` ci-dessous, puis suivez le [guide d'installation](https://github.com/belprod/belsign/blob/main/docs/installation.md)."
    echo "**Mise à jour** : en un clic depuis Réglages > Sauvegarde et mises à jour, ou par FTP en écrasant les fichiers ; la base se met à jour automatiquement."
    echo
    echo "Empreinte SHA-256 : \`$(cut -d' ' -f1 "${ZIP}.sha256")\`"
} >> "${NOTES}"

git tag -a "${TAG}" -m "Belsign ${VERSION}"

echo
echo "Pret a publier ${TAG} :"
echo "  archive : $(basename "${ZIP}") ($(du -h "${ZIP}" | cut -f1))"
echo "  depot   : $(git remote get-url origin 2>/dev/null || echo 'aucun remote origin')"
echo
read -r -p "Pousser le depot et publier la version sur GitHub ? (o/N) " answer

if [ "${answer}" != "o" ] && [ "${answer}" != "O" ]; then
    echo "Annule. Le commit et le tag ${TAG} restent en local (git tag -d ${TAG} pour retirer le tag)."
    exit 0
fi

git push origin HEAD --follow-tags
gh release create "${TAG}" "${ZIP}" "${ZIP}.sha256" --title "Belsign ${VERSION}" --notes-file "${NOTES}" --verify-tag
echo "Version publiee : $(gh release view "${TAG}" --json url -q .url)"
