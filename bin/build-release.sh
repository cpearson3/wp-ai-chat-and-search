#!/usr/bin/env bash
set -euo pipefail

PLUGIN_SLUG="wp-ai-search"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
PACKAGE_DIR="${BUILD_DIR}/${PLUGIN_SLUG}"
ZIP_FILE="${BUILD_DIR}/${PLUGIN_SLUG}.zip"

cd "${ROOT_DIR}"

for asset in build/index.js build/index.asset.php src/block/block.json; do
  if [[ ! -s "${asset}" ]]; then
    printf 'Missing release asset: %s\nRun npm run build before packaging.\n' "${asset}" >&2
    exit 1
  fi
done

rm -rf "${PACKAGE_DIR}" "${ZIP_FILE}"
mkdir -p "${PACKAGE_DIR}"

rsync -am \
  --exclude-from="${ROOT_DIR}/.distignore" \
  ./ "${PACKAGE_DIR}/"

mkdir -p "${PACKAGE_DIR}/build"
rsync -am \
  --include="index.js" \
  --include="index.asset.php" \
  --include="block/" \
  --include="block/***" \
  --exclude="*" \
  "${BUILD_DIR}/" "${PACKAGE_DIR}/build/"

(
  cd "${BUILD_DIR}"
  zip -qr "${ZIP_FILE}" "${PLUGIN_SLUG}"
)

echo "Built ${ZIP_FILE}"
