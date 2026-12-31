#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# CONFIGURACIÓN HOMOLOGADA DEL PACKAGE (Manual de Sincronización)
# ==============================================================================
DEFAULT_REF_BASE="framework-base"       # BASE_BRANCH
PACKAGE_DIR="packages/ringcode"         # PACKAGE_DIR
PACKAGE_NAME="ringcode/core"            # PACKAGE_NAME
VALIDATE_COMPOSER_JSON=1                # 1 = validar semánticamente composer.json
# ==============================================================================

REF_BASE="${1:-$DEFAULT_REF_BASE}"
MODE="${2:-confirmed}"

if ! git rev-parse --show-toplevel >/dev/null 2>&1; then
  echo "ERROR: el directorio actual no es un repositorio Git." >&2
  exit 2
fi

if ! git rev-parse --verify "$REF_BASE" >/dev/null 2>&1; then
  echo "ERROR: no existe la referencia base '$REF_BASE'." >&2
  exit 2
fi

if [[ "$MODE" != "confirmed" && "$MODE" != "local" ]]; then
  echo "ERROR: modo inválido '$MODE'. Usa 'confirmed' o 'local'." >&2
  exit 2
fi

is_allowed() {
  case "$1" in
    composer.json|composer.lock|"${PACKAGE_DIR}"/*|.github/*|docs/*|public/ayuda/*) return 0 ;;
    *) return 1 ;;
  esac
}

mapfile -t paths < <(git -c core.quotePath=false diff --name-only --no-renames "$REF_BASE" HEAD)
if [[ "$MODE" == "local" ]]; then
  mapfile -t working < <(git -c core.quotePath=false diff --name-only --no-renames HEAD)
  mapfile -t untracked < <(git -c core.quotePath=false ls-files --others --exclude-standard)
  paths+=("${working[@]}" "${untracked[@]}")
fi

violations=()
declare -A seen=()
for path in "${paths[@]}"; do
  [[ -z "$path" || -n "${seen[$path]:-}" ]] && continue
  seen[$path]=1
  if ! is_allowed "$path"; then
    violations+=("$path")
  fi
done

if [[ "$VALIDATE_COMPOSER_JSON" == "1" && -n "${seen[composer.json]:-}" ]]; then
  if ! REF_BASE="$REF_BASE" PACKAGE_DIR="$PACKAGE_DIR" PACKAGE_NAME="$PACKAGE_NAME" php -r '
    $refBase = getenv("REF_BASE");
    $packageDir = getenv("PACKAGE_DIR");
    $packageName = getenv("PACKAGE_NAME");

    $baseRaw = shell_exec("git show " . escapeshellarg($refBase . ":composer.json"));
    if (!is_string($baseRaw) || $baseRaw === "") {
        exit(1);
    }

    $base = json_decode($baseRaw, true, 512, JSON_THROW_ON_ERROR);
    $current = json_decode((string) file_get_contents("composer.json"), true, 512, JSON_THROW_ON_ERROR);

    foreach ([&$base, &$current] as &$composer) {
        $composer["repositories"] = array_values(array_filter(
            $composer["repositories"] ?? [],
            static fn (mixed $repo): bool => !is_array($repo) || (($repo["url"] ?? null) !== $packageDir)
        ));
        if ($composer["repositories"] === []) {
            unset($composer["repositories"]);
        }
        if (isset($composer["require"]) && is_array($composer["require"])) {
            unset($composer["require"][$packageName]);
        }
    }
    unset($composer);

    $normalize = static function (mixed $value) use (&$normalize): mixed {
        if (!is_array($value)) {
            return $value;
        }
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = $normalize($item);
        }
        if (!array_is_list($result)) {
            ksort($result, SORT_STRING);
        }
        return $result;
    };

    exit($normalize($base) === $normalize($current) ? 0 : 1);
  ' --; then
    violations+=("composer.json (cambio fuera del registro de ${PACKAGE_NAME})")
  fi
fi

if ((${#violations[@]} > 0)); then
  echo "ERROR: se detectaron cambios fuera de la frontera permitida:" >&2
  printf ' - %s\n' "${violations[@]}" >&2
  exit 1
fi

echo "OK: la frontera de inmutabilidad de RingCode está intacta."
