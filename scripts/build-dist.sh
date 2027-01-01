#!/usr/bin/env bash
#
# Construit l'archive de distribution a partir du DERNIER COMMIT :
#   dist/belsign-X.Y.Z.zip et dist/belsign-X.Y.Z.zip.sha256
#
#   bash scripts/build-dist.sh
#
# Les dependances sont installees depuis composer.lock, puis allegees de
# tout ce qui ne sert pas en production (polices, documentation, outils).

set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="$(git show HEAD:VERSION | tr -d '[:space:]')"
NAME="belsign-${VERSION}"
ZIP="${PWD}/dist/${NAME}.zip"

[[ "${VERSION}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "VERSION invalide : ${VERSION}" >&2; exit 1; }
git diff --quiet HEAD -- || echo "Attention : des modifications non commitees ne seront pas dans l'archive." >&2

WORK="$(mktemp -d)"
trap 'rm -rf "${WORK}"' EXIT
STAGE="${WORK}/${NAME}"

mkdir -p "${STAGE}" dist
git archive HEAD | tar -x -C "${STAGE}"

echo "> Dependances de production"
# Version fixe : le resultat ne depend pas du depot git environnant.
(cd "${STAGE}" && COMPOSER_ROOT_VERSION="1.0.0+no-version-set" composer install \
    --no-dev --prefer-dist --classmap-authoritative --no-interaction --no-progress --quiet)

echo "> Allegement"
V="${STAGE}/vendor"
FONTS="${V}/dompdf/dompdf/lib/fonts"

# Documentation, tests et outils des dependances (jamais les licences).
find "${V}" -type f \( -name '*.md' -o -name 'phpunit.xml*' -o -name 'rector-migrate.php' -o -name 'mustRead.html' \) \
    ! -iname 'LICENSE*' -delete
rm -rf "${V}/phpmailer/phpmailer/get_oauth_token.php" "${V}/phpmailer/phpmailer/language"

# Les PDF n'utilisent que DejaVu Sans : les autres familles sont retirees,
# ainsi que leur declaration.
rm -f "${FONTS}"/DejaVuSansMono* "${FONTS}"/DejaVuSerif*
php -r '
    $file = $argv[1];
    $fonts = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    unset($fonts["dejavu sans mono"], $fonts["dejavu serif"]);
    file_put_contents($file, json_encode($fonts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
' "${FONTS}/installed-fonts.dist.json"

# vendor/ n'est pas versionne : son interdiction d'acces est ajoutee ici.
cp scripts/.htaccess "${V}/.htaccess"

# Fichiers reserves au developpement.
rm -rf "${STAGE}/.gitignore" "${STAGE}/composer.lock" "${STAGE}/scripts/build-dist.sh" "${STAGE}/tests" \
    "${STAGE}/scripts/publier-version.sh" "${STAGE}/.github" "${STAGE}/docs/images" "${STAGE}/CONTRIBUTING.md" "${STAGE}/SECURITY.md"
find "${STAGE}" -name '.DS_Store' -delete

[ ! -e "${STAGE}/config/.env" ] || { echo "config/.env ne doit jamais etre distribue." >&2; exit 1; }

echo "> Archive"
rm -f "${ZIP}" "${ZIP}.sha256"
(cd "${WORK}" && zip -qrX "${ZIP}" "${NAME}")
(cd dist && shasum -a 256 "${NAME}.zip" > "${NAME}.zip.sha256")

echo "dist/${NAME}.zip ($(du -h "${ZIP}" | cut -f1))"
