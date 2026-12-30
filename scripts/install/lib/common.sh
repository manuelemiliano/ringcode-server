#!/usr/bin/env bash
# =============================================================================
# Mañutí - Librería común para el instalador universal
# =============================================================================

# Colores ANSI (desactivados si no hay TTY)
if [[ -t 1 ]]; then
    C_RESET='\033[0m'
    C_BOLD='\033[1m'
    C_RED='\033[0;31m'
    C_GREEN='\033[0;32m'
    C_YELLOW='\033[0;33m'
    C_BLUE='\033[0;34m'
    C_CYAN='\033[0;36m'
    C_GRAY='\033[0;90m'
else
    C_RESET='' C_BOLD='' C_RED='' C_GREEN='' C_YELLOW='' C_BLUE='' C_CYAN='' C_GRAY=''
fi

LOG_FILE="${LOG_FILE:-/var/log/manuti-install-$(date +%Y%m%d-%H%M%S).log}"

# -----------------------------------------------------------------------------
# Logging
# -----------------------------------------------------------------------------
init_logging() {
    mkdir -p "$(dirname "$LOG_FILE")" 2>/dev/null || LOG_FILE="/tmp/manuti-install-$(date +%Y%m%d-%H%M%S).log"
    touch "$LOG_FILE" 2>/dev/null || true
    log_file_only "==== Inicio de instalación Mañutí ($(date -Iseconds)) ===="
}

log_file_only() {
    if [[ -n "${LOG_FILE:-}" ]]; then
        printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$LOG_FILE" 2>/dev/null || true
    fi
}

log_info() {
    if [[ "${WIZ_GO_BACK:-false}" != "true" && "${WIZ_REPLAY_UNTIL:-0}" -eq 0 ]]; then
        printf '%b[INFO]%b %s\n' "$C_BLUE" "$C_RESET" "$*"
    fi
    log_file_only "[INFO] $*"
}

log_ok() {
    if [[ "${WIZ_GO_BACK:-false}" != "true" && "${WIZ_REPLAY_UNTIL:-0}" -eq 0 ]]; then
        printf '%b[ OK ]%b %s\n' "$C_GREEN" "$C_RESET" "$*"
    fi
    log_file_only "[ OK ] $*"
}

log_warn() {
    if [[ "${WIZ_GO_BACK:-false}" != "true" && "${WIZ_REPLAY_UNTIL:-0}" -eq 0 ]]; then
        printf '%b[WARN]%b %s\n' "$C_YELLOW" "$C_RESET" "$*" >&2
    fi
    log_file_only "[WARN] $*"
}

log_error() {
    printf '%b[ERR ]%b %s\n' "$C_RED" "$C_RESET" "$*" >&2
    log_file_only "[ERR ] $*"
}

log_section() {
    WIZ_CURRENT_SECTION="$*"
    if [[ "${WIZ_ACTIVE:-false}" != "true" ]]; then
        printf '\n%b════════════════════════════════════════════════════════════%b\n' "$C_CYAN" "$C_RESET"
        printf '%b  %s%b\n' "${C_BOLD}${C_CYAN}" "$*" "$C_RESET"
        printf '%b════════════════════════════════════════════════════════════%b\n' "$C_CYAN" "$C_RESET"
    fi
    log_file_only "=== $* ==="
}

die() {
    log_error "$*"
    log_error "Revisa el log completo en: ${LOG_FILE}"
    exit 1
}

# -----------------------------------------------------------------------------
# Verificaciones de sistema
# -----------------------------------------------------------------------------
require_root() {
    if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
        die "Este script debe ejecutarse como root o con sudo: sudo bash $0"
    fi
}

detect_os() {
    if [[ -f /etc/os-release ]]; then
        # shellcheck source=/dev/null
        . /etc/os-release
        OS_ID="${ID:-unknown}"
        OS_VERSION_ID="${VERSION_ID:-unknown}"
        OS_CODENAME="${VERSION_CODENAME:-${UBUNTU_CODENAME:-unknown}}"
        OS_PRETTY="${PRETTY_NAME:-$OS_ID $OS_VERSION_ID}"
    else
        OS_ID="unknown"
        OS_VERSION_ID="unknown"
        OS_CODENAME="unknown"
        OS_PRETTY="Linux desconocido"
    fi
    SERVER_ARCH="$(dpkg --print-architecture 2>/dev/null || uname -m)"
    SERVER_IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
    SERVER_IP="${SERVER_IP:-127.0.0.1}"

    export OS_ID OS_VERSION_ID OS_CODENAME OS_PRETTY SERVER_ARCH SERVER_IP
}

has_component() {
    local target="$1"
    local c
    for c in "${SELECTED_COMPONENTS[@]}"; do
        [[ "$c" == "$target" ]] && return 0
    done
    return 1
}

# -----------------------------------------------------------------------------
# Progreso, estado del wizard y metadatos de preguntas
# -----------------------------------------------------------------------------
Q_CURRENT=0
Q_TOTAL=1
Q_DESC=""
Q_ENV=""

WIZ_ACTIVE=false
WIZ_CURRENT_SECTION=""
WIZ_NOTICE=""
WIZ_STEP=0
WIZ_REPLAY_UNTIL=0
WIZ_GO_BACK=false
WIZ_BACK_TOKEN="__WIZ_BACK__"
WIZ_INPUTRC=""
declare -a WIZ_ANSWERS=()

init_wizard_inputrc() {
    if [[ -n "$WIZ_INPUTRC" && -f "$WIZ_INPUTRC" ]]; then
        return 0
    fi
    WIZ_INPUTRC="$(mktemp -t manuti-inputrc.XXXXXX 2>/dev/null || echo "")"
    if [[ -n "$WIZ_INPUTRC" ]]; then
        {
            if [[ -f /etc/inputrc ]]; then
                echo '$include /etc/inputrc'
            fi
            echo '"\C-b": "\C-a\C-k__WIZ_BACK__\r"'
        } > "$WIZ_INPUTRC"
    fi
}

cleanup_wizard_inputrc() {
    if [[ -n "${WIZ_INPUTRC:-}" && -f "$WIZ_INPUTRC" ]]; then
        rm -f "$WIZ_INPUTRC"
    fi
    WIZ_INPUTRC=""
}

clear_wizard_screen() {
    if [[ -t 1 ]]; then
        # Limpia pantalla visible (\033[2J), mueve cursor al inicio (\033[H)
        # y limpia también el historial/scrollback (\033[3J) para que no queden preguntas apiladas.
        printf '\033[H\033[2J\033[3J'
    fi
}

# Lee una línea del usuario soportando edición con readline y Ctrl+B / "<<" para retroceder.
# Retorna:
#   0 -> valor normal en la variable indicada
#   1 -> el usuario pidió retroceder (WIZ_GO_BACK=true, WIZ_REPLAY_UNTIL configurado)
#   2 -> ya estaba en la primera pregunta (se debe re-preguntar)
wizard_read() {
    local _out_var="$1"
    local _prompt_text="$2"
    local _input=""

    if [[ -t 0 && -n "${WIZ_INPUTRC:-}" && -f "$WIZ_INPUTRC" ]]; then
        INPUTRC="$WIZ_INPUTRC" read -e -r -p "$_prompt_text" _input || true
    else
        read -r -p "$_prompt_text" _input || true
    fi

    if [[ "$_input" == "$WIZ_BACK_TOKEN" || "$_input" == "<<" ]]; then
        if (( WIZ_STEP <= 1 )); then
            WIZ_NOTICE="Ya estás en la primera pregunta."
            return 2
        fi
        WIZ_REPLAY_UNTIL=$(( WIZ_STEP - 1 ))
        WIZ_GO_BACK=true
        return 1
    fi

    printf -v "$_out_var" '%s' "$_input"
    return 0
}

set_question_total() {
    Q_CURRENT=0
    Q_TOTAL="${1:-1}"
    if (( Q_TOTAL < 1 )); then
        Q_TOTAL=1
    fi
}

# Uso: set_q_meta "Para qué sirve y qué valor se espera" "VARIABLE_ENV (opcional)"
set_q_meta() {
    Q_DESC="${1:-}"
    Q_ENV="${2:-}"
}

render_progress_bar() {
    local current="$1"
    local total="$2"
    local width=28
    local pct=0
    if (( total > 0 )); then
        pct=$(( current * 100 / total ))
        if (( pct > 100 )); then
            pct=100
        fi
    fi
    local filled=$(( pct * width / 100 ))
    local empty=$(( width - filled ))
    local bar_fill=""
    local bar_empty=""
    local i
    for (( i=0; i<filled; i++ )); do bar_fill+="█"; done
    for (( i=0; i<empty; i++ )); do bar_empty+="░"; done

    printf '%b[%s%s] %3d%% (%d/%d)%b\n' \
        "$C_CYAN" "$bar_fill" "$bar_empty" "$pct" "$current" "$total" "$C_RESET"
}

show_question_header() {
    if [[ "${NON_INTERACTIVE:-false}" == "true" ]]; then
        return 0
    fi
    if [[ "${WIZ_GO_BACK:-false}" == "true" || "${WIZ_REPLAY_UNTIL:-0}" -gt 0 ]]; then
        return 0
    fi
    Q_CURRENT=$(( Q_CURRENT + 1 ))
    if (( Q_CURRENT > Q_TOTAL )); then
        Q_TOTAL="$Q_CURRENT"
    fi

    if [[ "${WIZ_ACTIVE:-false}" == "true" ]]; then
        clear_wizard_screen
        printf '%b════════════════════════════════════════════════════════════%b\n' "$C_CYAN" "$C_RESET"
        printf '%b  Instalador Universal de Mañutí%b\n' "${C_BOLD}${C_CYAN}" "$C_RESET"
        printf '%b════════════════════════════════════════════════════════════%b\n' "$C_CYAN" "$C_RESET"
        printf '%b  Sistema:%b %s (%s) | Arch: %s | IP: %s\n' \
            "$C_GRAY" "$C_RESET" "${OS_PRETTY:-}" "${OS_CODENAME:-}" "${SERVER_ARCH:-}" "${SERVER_IP:-}"
        if [[ -n "${WIZ_CURRENT_SECTION:-}" && "$WIZ_CURRENT_SECTION" != "Instalador Universal de Mañutí" ]]; then
            printf '%b  Sección:%b %b%s%b\n' "$C_GRAY" "$C_RESET" "$C_BOLD" "$WIZ_CURRENT_SECTION" "$C_RESET"
        fi
        printf '\n'
    else
        printf '\n'
    fi

    render_progress_bar "$Q_CURRENT" "$Q_TOTAL"
    if [[ -n "$Q_DESC" ]]; then
        printf '  %bInfo:%b %s\n' "$C_GRAY" "$C_RESET" "$Q_DESC"
    fi
    if [[ -n "$Q_ENV" ]]; then
        printf '  %bSe usa en:%b %b%s%b\n' "$C_GRAY" "$C_RESET" "$C_YELLOW" "$Q_ENV" "$C_RESET"
    fi
    if [[ "${WIZ_ACTIVE:-false}" == "true" ]]; then
        if (( WIZ_STEP > 1 )); then
            printf '  %bNavegación:%b Enter = usar valor entre [...] y continuar | %bCtrl+B%b (o %b<<%b) = anterior\n' \
                "$C_GRAY" "$C_RESET" "$C_CYAN" "$C_RESET" "$C_CYAN" "$C_RESET"
        else
            printf '  %bNavegación:%b Enter = usar valor entre [...] y continuar\n' \
                "$C_GRAY" "$C_RESET"
        fi
    fi
    if [[ -n "${WIZ_NOTICE:-}" ]]; then
        printf '  %b[AVISO]%b %s\n' "$C_YELLOW" "$C_RESET" "$WIZ_NOTICE"
        WIZ_NOTICE=""
    fi
    printf '\n'
    Q_DESC=""
    Q_ENV=""
}

# -----------------------------------------------------------------------------
# Normalización y validación de tamaños (ej. "100" -> "100M")
# -----------------------------------------------------------------------------
normalize_size_value() {
    local raw="${1:-}"
    raw="${raw//[[:space:]]/}"
    if [[ "$raw" =~ ^[0-9]+$ ]]; then
        printf '%sM' "$raw"
    elif [[ "$raw" =~ ^([0-9]+)([mMgGkK])$ ]]; then
        printf '%s%s' "${BASH_REMATCH[1]}" "${BASH_REMATCH[2]^^}"
    else
        printf '%s' "$raw"
    fi
}

size_to_kb() {
    local val
    val="$(normalize_size_value "$1")"
    if [[ "$val" =~ ^([0-9]+)K$ ]]; then
        echo "${BASH_REMATCH[1]}"
    elif [[ "$val" =~ ^([0-9]+)M$ ]]; then
        echo "$(( BASH_REMATCH[1] * 1024 ))"
    elif [[ "$val" =~ ^([0-9]+)G$ ]]; then
        echo "$(( BASH_REMATCH[1] * 1024 * 1024 ))"
    else
        echo "0"
    fi
}

# -----------------------------------------------------------------------------
# Prompts interactivos (con soporte de historial / Ctrl+B para retroceder)
# -----------------------------------------------------------------------------
# Uso: ask_text VAR_NAME "Pregunta" "valor_por_defecto"
ask_text() {
    local var_name="$1"
    local prompt="$2"
    local default="${3:-}"
    local value=""
    local shown_default="$default"
    local rc=0

    if [[ "${NON_INTERACTIVE:-false}" == "true" ]]; then
        printf -v "$var_name" '%s' "${!var_name:-$default}"
        return 0
    fi

    if [[ "${WIZ_GO_BACK:-false}" == "true" ]]; then
        return 0
    fi

    WIZ_STEP=$(( WIZ_STEP + 1 ))
    if (( WIZ_REPLAY_UNTIL > 0 )); then
        if (( WIZ_STEP < WIZ_REPLAY_UNTIL )); then
            Q_CURRENT=$(( Q_CURRENT + 1 ))
            printf -v "$var_name" '%s' "${WIZ_ANSWERS[$WIZ_STEP]:-$default}"
            return 0
        fi
        WIZ_REPLAY_UNTIL=0
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]:-$default}"
    elif [[ -n "${WIZ_ANSWERS[$WIZ_STEP]+x}" ]]; then
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]}"
    fi

    local prompt_str
    if [[ -n "$shown_default" ]]; then
        prompt_str="? ${prompt} [${shown_default}]: "
    else
        prompt_str="? ${prompt}: "
    fi

    while true; do
        show_question_header
        wizard_read value "$prompt_str" || rc=$?
        if (( rc == 1 )); then
            return 0
        elif (( rc == 2 )); then
            rc=0
            Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
            continue
        fi
        break
    done

    value="${value:-$shown_default}"
    WIZ_ANSWERS[$WIZ_STEP]="$value"
    printf -v "$var_name" '%s' "$value"
}

# Uso: ask_secret VAR_NAME "Pregunta" "valor_por_defecto"
# Visible para permitir verificar la contraseña antes de instalar.
ask_secret() {
    local var_name="$1"
    local prompt="$2"
    local default="${3:-}"
    local value=""
    local shown_default="$default"
    local rc=0

    if [[ "${NON_INTERACTIVE:-false}" == "true" ]]; then
        printf -v "$var_name" '%s' "${!var_name:-$default}"
        return 0
    fi

    if [[ "${WIZ_GO_BACK:-false}" == "true" ]]; then
        return 0
    fi

    WIZ_STEP=$(( WIZ_STEP + 1 ))
    if (( WIZ_REPLAY_UNTIL > 0 )); then
        if (( WIZ_STEP < WIZ_REPLAY_UNTIL )); then
            Q_CURRENT=$(( Q_CURRENT + 1 ))
            printf -v "$var_name" '%s' "${WIZ_ANSWERS[$WIZ_STEP]:-$default}"
            return 0
        fi
        WIZ_REPLAY_UNTIL=0
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]:-$default}"
    elif [[ -n "${WIZ_ANSWERS[$WIZ_STEP]+x}" ]]; then
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]}"
    fi

    local prompt_str
    if [[ -n "$shown_default" ]]; then
        prompt_str="? ${prompt} [${shown_default}]: "
    else
        prompt_str="? ${prompt}: "
    fi

    show_question_header

    while true; do
        rc=0
        wizard_read value "$prompt_str" || rc=$?
        if (( rc == 1 )); then
            return 0
        elif (( rc == 2 )); then
            Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
            show_question_header
            continue
        fi
        if [[ -z "$value" && -n "$shown_default" ]]; then
            value="$shown_default"
        fi
        if [[ -z "$value" ]]; then
            log_warn "Este campo no puede quedar vacío."
            continue
        fi
        break
    done

    WIZ_ANSWERS[$WIZ_STEP]="$value"
    printf -v "$var_name" '%s' "$value"
}

# Uso: ask_yes_no VAR_NAME "Pregunta" "y"|"n"
ask_yes_no() {
    local var_name="$1"
    local prompt="$2"
    local default="${3:-y}"
    local hint="S/n"
    local chosen_default="$default"
    local answer=""
    local rc=0

    [[ "$default" == "n" ]] && hint="s/N"

    if [[ "${NON_INTERACTIVE:-false}" == "true" ]]; then
        local current="${!var_name:-$default}"
        if [[ "$current" =~ ^[sSyY1]$ || "$current" == "true" ]]; then
            printf -v "$var_name" '%s' "true"
        else
            printf -v "$var_name" '%s' "false"
        fi
        return 0
    fi

    if [[ "${WIZ_GO_BACK:-false}" == "true" ]]; then
        return 0
    fi

    WIZ_STEP=$(( WIZ_STEP + 1 ))
    if (( WIZ_REPLAY_UNTIL > 0 )); then
        if (( WIZ_STEP < WIZ_REPLAY_UNTIL )); then
            Q_CURRENT=$(( Q_CURRENT + 1 ))
            printf -v "$var_name" '%s' "${WIZ_ANSWERS[$WIZ_STEP]:-false}"
            return 0
        fi
        WIZ_REPLAY_UNTIL=0
        if [[ "${WIZ_ANSWERS[$WIZ_STEP]:-}" == "true" ]]; then
            hint="S/n"; chosen_default="s"
        elif [[ "${WIZ_ANSWERS[$WIZ_STEP]:-}" == "false" ]]; then
            hint="s/N"; chosen_default="n"
        fi
    elif [[ -n "${WIZ_ANSWERS[$WIZ_STEP]+x}" ]]; then
        if [[ "${WIZ_ANSWERS[$WIZ_STEP]}" == "true" ]]; then
            hint="S/n"; chosen_default="s"
        elif [[ "${WIZ_ANSWERS[$WIZ_STEP]}" == "false" ]]; then
            hint="s/N"; chosen_default="n"
        fi
    fi

    show_question_header

    while true; do
        rc=0
        wizard_read answer "? ${prompt} [${hint}]: " || rc=$?
        if (( rc == 1 )); then
            return 0
        elif (( rc == 2 )); then
            Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
            show_question_header
            continue
        fi
        answer="${answer:-$chosen_default}"
        case "${answer,,}" in
            s|si|sí|y|yes|1|true)
                WIZ_ANSWERS[$WIZ_STEP]="true"
                printf -v "$var_name" '%s' "true"
                return 0
                ;;
            n|no|0|false)
                WIZ_ANSWERS[$WIZ_STEP]="false"
                printf -v "$var_name" '%s' "false"
                return 0
                ;;
            *)
                log_warn "Responde 's' (sí) o 'n' (no)."
                ;;
        esac
    done
}

# Uso: ask_choice VAR_NAME "Título" DEFAULT_INDEX "opción1" "opción2" ...
# Asigna en VAR_NAME el índice 1-based elegido.
ask_choice() {
    local var_name="$1"
    local title="$2"
    local default_idx="$3"
    shift 3
    local options=("$@")
    local count="${#options[@]}"
    local choice=""
    local shown_default="$default_idx"
    local rc=0

    if [[ "${NON_INTERACTIVE:-false}" == "true" ]]; then
        printf -v "$var_name" '%s' "${!var_name:-$default_idx}"
        return 0
    fi

    if [[ "${WIZ_GO_BACK:-false}" == "true" ]]; then
        return 0
    fi

    WIZ_STEP=$(( WIZ_STEP + 1 ))
    if (( WIZ_REPLAY_UNTIL > 0 )); then
        if (( WIZ_STEP < WIZ_REPLAY_UNTIL )); then
            Q_CURRENT=$(( Q_CURRENT + 1 ))
            printf -v "$var_name" '%s' "${WIZ_ANSWERS[$WIZ_STEP]:-$default_idx}"
            return 0
        fi
        WIZ_REPLAY_UNTIL=0
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]:-$default_idx}"
    elif [[ -n "${WIZ_ANSWERS[$WIZ_STEP]+x}" ]]; then
        shown_default="${WIZ_ANSWERS[$WIZ_STEP]}"
    fi

    show_question_header

    printf '%b%s%b\n' "$C_BOLD" "$title" "$C_RESET"
    local i
    for (( i=0; i<count; i++ )); do
        printf '  %b%d)%b %s\n' "$C_CYAN" "$((i+1))" "$C_RESET" "${options[$i]}"
    done

    while true; do
        rc=0
        wizard_read choice "? Selecciona una opción (1-${count}) [${shown_default}]: " || rc=$?
        if (( rc == 1 )); then
            return 0
        elif (( rc == 2 )); then
            Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
            show_question_header
            printf '%b%s%b\n' "$C_BOLD" "$title" "$C_RESET"
            for (( i=0; i<count; i++ )); do
                printf '  %b%d)%b %s\n' "$C_CYAN" "$((i+1))" "$C_RESET" "${options[$i]}"
            done
            continue
        fi
        choice="${choice:-$shown_default}"
        if [[ "$choice" =~ ^[0-9]+$ ]] && (( choice >= 1 && choice <= count )); then
            WIZ_ANSWERS[$WIZ_STEP]="$choice"
            printf -v "$var_name" '%s' "$choice"
            return 0
        fi
        log_warn "Opción inválida. Ingresa un número entre 1 y ${count}."
    done
}

# Uso: ask_multi_select ARRAY_NAME "Título" "clave:Etiqueta" ...
# Permite ingresar números separados por coma o espacio (ej: 1,3,5 o "all").
ask_multi_select() {
    local array_name="$1"
    local title="$2"
    shift 2
    local items=("$@")
    local count="${#items[@]}"
    local keys=()
    local labels=()
    local item key label
    local shown_default=""
    local rc=0

    for item in "${items[@]}"; do
        key="${item%%:*}"
        label="${item#*:}"
        keys+=("$key")
        labels+=("$label")
    done

    if [[ "${WIZ_GO_BACK:-false}" == "true" ]]; then
        return 0
    fi

    WIZ_STEP=$(( WIZ_STEP + 1 ))
    if (( WIZ_REPLAY_UNTIL > 0 )); then
        if (( WIZ_STEP < WIZ_REPLAY_UNTIL )); then
            Q_CURRENT=$(( Q_CURRENT + 1 ))
            local saved_keys=()
            read -r -a saved_keys <<< "${WIZ_ANSWERS[$WIZ_STEP]:-}"
            eval "$array_name=(\"\${saved_keys[@]}\")"
            return 0
        fi
        WIZ_REPLAY_UNTIL=0
    fi

    # Si ya había una selección previa para este paso, mostrar los índices entre [...]
    if [[ -n "${WIZ_ANSWERS[$WIZ_STEP]:-}" ]]; then
        local prev_keys=() prev_idxs=() pk i
        read -r -a prev_keys <<< "${WIZ_ANSWERS[$WIZ_STEP]}"
        for pk in "${prev_keys[@]}"; do
            for (( i=0; i<count; i++ )); do
                if [[ "${keys[$i]}" == "$pk" ]]; then
                    prev_idxs+=("$((i + 1))")
                    break
                fi
            done
        done
        local IFS=','
        shown_default="${prev_idxs[*]}"
    fi

    show_question_header

    printf '%b%s%b\n' "$C_BOLD" "$title" "$C_RESET"
    local i
    for (( i=0; i<count; i++ )); do
        printf '  %b%d)%b %s\n' "$C_CYAN" "$((i+1))" "$C_RESET" "${labels[$i]}"
    done
    printf '  %bA)%b Seleccionar todos\n' "$C_CYAN" "$C_RESET"

    local prompt_str
    if [[ -n "$shown_default" ]]; then
        prompt_str="? Ingresa los números separados por coma (ej: 1,3,7) [${shown_default}]: "
    else
        prompt_str="? Ingresa los números separados por coma (ej: 1,3,7): "
    fi

    local selection=""
    local result=()
    while true; do
        rc=0
        wizard_read selection "$prompt_str" || rc=$?
        if (( rc == 1 )); then
            return 0
        elif (( rc == 2 )); then
            Q_CURRENT=$(( Q_CURRENT > 0 ? Q_CURRENT - 1 : 0 ))
            show_question_header
            printf '%b%s%b\n' "$C_BOLD" "$title" "$C_RESET"
            for (( i=0; i<count; i++ )); do
                printf '  %b%d)%b %s\n' "$C_CYAN" "$((i+1))" "$C_RESET" "${labels[$i]}"
            done
            printf '  %bA)%b Seleccionar todos\n' "$C_CYAN" "$C_RESET"
            continue
        fi
        selection="${selection:-$shown_default}"
        selection="${selection//,/ }"
        selection="${selection//;/ }"

        result=()
        if [[ "${selection,,}" == "a" || "${selection,,}" == "all" || "${selection,,}" == "todos" ]]; then
            result=("${keys[@]}")
        else
            local valid=true
            local token idx existing found
            for token in $selection; do
                if [[ "$token" =~ ^[0-9]+$ ]] && (( token >= 1 && token <= count )); then
                    idx=$((token - 1))
                    found=false
                    for existing in "${result[@]}"; do
                        [[ "$existing" == "${keys[$idx]}" ]] && found=true && break
                    done
                    [[ "$found" == "false" ]] && result+=("${keys[$idx]}")
                else
                    valid=false
                    break
                fi
            done
            if [[ "$valid" == "false" || "${#result[@]}" -eq 0 ]]; then
                log_warn "Selección inválida. Usa números entre 1 y ${count} separados por coma, o 'A'."
                continue
            fi
        fi
        break
    done

    WIZ_ANSWERS[$WIZ_STEP]="${result[*]}"
    eval "$array_name=(\"\${result[@]}\")"
}

# -----------------------------------------------------------------------------
# Utilidades de ejecución y archivos
# -----------------------------------------------------------------------------
apt_update_once() {
    if [[ "${APT_UPDATED:-false}" != "true" ]]; then
        log_info "Actualizando índices de paquetes (apt-get update)..."
        DEBIAN_FRONTEND=noninteractive apt-get update -y
        APT_UPDATED=true
    fi
}

apt_install() {
    apt_update_once
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends "$@"
}

# Actualiza o agrega una variable en un archivo .env sin duplicar claves.
# Uso: set_env_var /ruta/.env CLAVE "valor"
set_env_var() {
    local env_file="$1"
    local key="$2"
    local value="$3"

    [[ -f "$env_file" ]] || touch "$env_file"

    python3 - "$env_file" "$key" "$value" <<'PYEOF'
import sys, re

path, key, value = sys.argv[1], sys.argv[2], sys.argv[3]
with open(path, 'r', encoding='utf-8') as f:
    lines = f.read().splitlines(keepends=True)

# Quitar saltos de línea finales solo para comparar; escribir limpiamente
new_line = f"{key}={value}\n"
pattern = re.compile(rf"^\s*{re.escape(key)}\s*=")

found = False
out = []
for line in lines:
    if pattern.match(line):
        if not found:
            out.append(new_line)
            found = True
        # Si estaba duplicada en .env.example, omitir duplicados
    else:
        out.append(line)

if not found:
    if out and not out[-1].endswith('\n'):
        out[-1] += '\n'
    out.append(new_line)

with open(path, 'w', encoding='utf-8') as f:
    f.writelines(out)
PYEOF
}

# Ejecuta un comando como el usuario dueño de la aplicación (no root).
run_as_app_user() {
    local user="${APP_USER:-www-data}"
    if [[ "$user" == "root" ]]; then
        bash -lc "$*"
    else
        su - "$user" -s /bin/bash -c "$*"
    fi
}

# Genera una cadena aleatoria alfanumérica (evita SIGPIPE con set -o pipefail)
rand_secret() {
    local len="${1:-24}"
    local raw=""
    while (( ${#raw} < len )); do
        raw+="$(dd if=/dev/urandom bs=256 count=1 2>/dev/null | LC_ALL=C tr -dc 'A-Za-z0-9')"
    done
    printf '%s' "${raw:0:len}"
}

# Normaliza un valor para .env: si contiene espacios o caracteres especiales, envuelve en comillas dobles
env_quote() {
    local val="$1"
    if [[ -z "$val" ]]; then
        printf ''
    elif [[ "$val" =~ [[:space:]#\$\'\"\\] ]]; then
        val="${val//\\/\\\\}"
        val="${val//\"/\\\"}"
        printf '"%s"' "$val"
    else
        printf '%s' "$val"
    fi
}

# Guarda las variables de configuración en un archivo reutilizable y legible
save_config_file() {
    local file="$1"
    local vars=(
        INSTALL_MODE
        APP_USER APP_DIR APP_REPO_URL APP_BRANCH APP_CLONE_REPO APP_REPO_PRIVATE APP_REPO_PAT
        APP_NAME APP_ENV APP_DEBUG APP_URL APP_DOMAIN TRUST_PROXIES
        UPLOAD_MAX_FILESIZE POST_MAX_SIZE CLIENT_MAX_BODY_SIZE
        PHP_VERSION NODE_VERSION_MAJOR
        DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD DB_ROOT_PASSWORD DB_BIND_ADDRESS DB_ALLOW_PREFLIGHT_GRANTS
        REDIS_HOST REDIS_PORT REDIS_PASSWORD REDIS_BIND_ADDRESS
        MONGO_HOST MONGO_PORT MONGO_DATABASE MONGO_USERNAME MONGO_PASSWORD MONGO_AUTH_ENABLED MONGO_BIND_ADDRESS
        MINIO_DATA_DIR MINIO_PORT MINIO_CONSOLE_PORT MINIO_ROOT_USER MINIO_ROOT_PASSWORD
        MINIO_BUCKET MINIO_ENDPOINT MINIO_PUBLIC_URL MINIO_SERVER_URL
        REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET REVERB_HOST REVERB_PORT REVERB_SCHEME
        VITE_REVERB_HOST VITE_REVERB_PORT VITE_REVERB_SCHEME
        MAIL_MAILER MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_PASSWORD MAIL_FROM_ADDRESS
        RUN_MIGRATIONS RUN_SEEDER
        LB_DOMAIN LB_PORT LB_NODES LB_REVERB_NODES LB_STICKY_METHOD
        BACKUP_PREFLIGHT_TEMP_DATABASE
        RINGCODE_HTTPS_MODE SECURITY_HSTS_ENABLED RINGCODE_DEFAULT_APP_ROLE RINGCODE_PUBLIC_QR_PREFIX
        RINGCODE_ANDROID_APP_URL RINGCODE_SNAPSHOT_DISK RINGCODE_SNAPSHOT_RETENTION_HOURS
        RINGCODE_EMAIL_VERIFICATION_TTL RINGCODE_PASSWORD_RESET_TTL RINGCODE_INVITE_CODE_TTL RINGCODE_VISITOR_TOKEN_TTL
        COTURN_INSTALL COTURN_REALM COTURN_PORT COTURN_MIN_PORT COTURN_MAX_PORT COTURN_EXTERNAL_IP
        COTURN_PUBLIC_HOST COTURN_STUN_URLS COTURN_TURN_URLS COTURN_STATIC_AUTH_SECRET COTURN_CREDENTIAL_TTL
        FCM_ENABLED FCM_PROJECT_ID FCM_CREDENTIALS_PATH FCM_TIMEOUT
    )

    mkdir -p "$(dirname "$file")"
    {
        echo "# Configuración generada por el instalador universal de Mañutí"
        echo "# Fecha: $(date -Iseconds)"
        echo "SELECTED_COMPONENTS=(${SELECTED_COMPONENTS[*]})"
        local v val
        for v in "${vars[@]}"; do
            if [[ -n "${!v+x}" ]]; then
                val="${!v}"
                if [[ -z "$val" ]]; then
                    printf '%s=""\n' "$v"
                elif [[ "$val" =~ [[:space:]#\$\'\"\\\*] ]]; then
                    val="${val//\\/\\\\}"
                    val="${val//\"/\\\"}"
                    printf '%s="%s"\n' "$v" "$val"
                else
                    printf '%s=%s\n' "$v" "$val"
                fi
            fi
        done
    } > "$file"

    local owner="${SUDO_USER:-${APP_USER:-root}}"
    if id "$owner" >/dev/null 2>&1; then
        chown "${owner}:${owner}" "$file" 2>/dev/null || chown "${owner}" "$file" 2>/dev/null || true
    fi
    chmod 600 "$file"
    log_ok "Configuración guardada en: ${file} (dueño: ${owner}, permisos 600)"
}
