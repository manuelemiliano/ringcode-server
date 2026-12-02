#!/usr/bin/env python3
"""
Auditor de archivos de configuración e infraestructura del framework (README.md).

Inspecciona de forma segura (solo lectura, sin exponer contraseñas ni secretos):
  - Nginx (/etc/nginx/sites-available y /etc/nginx/sites-enabled)
  - Supervisor (/etc/supervisor/conf.d: horizon y reverb) + procesos activos
  - MinIO (/etc/default/minio, volumen de datos, cliente mc y coherencia S3/.env)
  - Servicios base y coherencia de dominio (.env, PHP-FPM, MongoDB, MariaDB, Redis y permisos)

Devuelve un JSON estructurado por stdout para su visualización en el Dashboard de Administración.
"""

from __future__ import annotations

import argparse
import configparser
import datetime
import glob
import grp
import json
import os
import pwd
import re
import shutil
import stat
import subprocess
import sys
from typing import Any
from urllib.parse import urlparse


def parse_env_file(path: str) -> tuple[dict[str, str], list[str]]:
    """Lee un archivo .env estilo dotenv (último valor gana) resolviendo ${VAR}."""
    values: dict[str, str] = {}
    duplicates: list[str] = []
    seen: set[str] = set()

    if not os.path.isfile(path) or not os.access(path, os.R_OK):
        return values, duplicates

    with open(path, "r", encoding="utf-8", errors="ignore") as fh:
        for raw_line in fh:
            line = raw_line.strip()
            if not line or line.startswith("#"):
                continue
            if line.startswith("export "):
                line = line[7:].strip()
            if "=" not in line:
                continue

            key, raw_val = line.split("=", 1)
            key = key.strip()
            if not key or not re.match(r"^[A-Za-z_][A-Za-z0-9_]*$", key):
                continue

            val = raw_val.strip()
            if val and val[0] in ('"', "'"):
                quote = val[0]
                end_idx = val.find(quote, 1)
                if end_idx != -1:
                    val = val[1:end_idx]
                else:
                    val = val.strip(quote)
            else:
                # Eliminar comentarios en línea precedidos por espacio
                val = re.split(r"\s+#", val, maxsplit=1)[0].strip()

            # Resolver referencias ${VAR}
            def _replace_var(match: re.Match[str]) -> str:
                ref = match.group(1)
                return values.get(ref, "")

            val = re.sub(r"\$\{([A-Za-z_][A-Za-z0-9_]*)\}", _replace_var, val)

            if key in seen and key not in duplicates:
                duplicates.append(key)
            seen.add(key)
            values[key] = val

    return values, duplicates


def check_systemd_service(service_names: list[str], skip: bool = False) -> dict[str, Any]:
    """Verifica el estado de un servicio systemd usando systemctl is-active."""
    primary = service_names[0]
    if skip:
        return {"name": primary, "active": True, "state": "skipped", "status_label": "Omitido"}

    systemctl_bin = shutil.which("systemctl")
    if not systemctl_bin:
        return {"name": primary, "active": False, "state": "unavailable", "status_label": "Sin systemctl"}

    last_state = "unknown"
    for name in service_names:
        try:
            res = subprocess.run(
                [systemctl_bin, "is-active", name],
                capture_output=True,
                text=True,
                timeout=3,
                check=False,
            )
            state = (res.stdout or res.stderr).strip().splitlines()[0] if (res.stdout or res.stderr).strip() else "unknown"
            last_state = state
            if res.returncode == 0 and state == "active":
                return {"name": name, "active": True, "state": "active", "status_label": "Activo"}
        except Exception:
            last_state = "error"

    return {
        "name": primary,
        "active": False,
        "state": last_state,
        "status_label": "Inactivo" if last_state in ("inactive", "dead", "failed") else last_state,
    }


def is_artisan_process_running(project_path: str, artisan_subcmd: str, skip: bool = False) -> bool | None:
    """Busca en /proc si existe un proceso PHP ejecutando {project_path}/artisan {subcmd}."""
    if skip:
        return None

    my_pid = str(os.getpid())
    target_artisan = os.path.normpath(os.path.join(project_path, "artisan"))

    for proc_file in glob.glob("/proc/[0-9]*/cmdline"):
        pid = proc_file.split("/")[2]
        if pid == my_pid:
            continue
        try:
            with open(proc_file, "rb") as fh:
                raw = fh.read()
            if not raw:
                continue
            parts = [p.decode("utf-8", "ignore") for p in raw.split(b"\x00") if p]
            if not parts:
                continue
            exe = os.path.basename(parts[0])
            if not exe.startswith("php"):
                continue
            cmd_joined = " ".join(parts)
            if target_artisan in cmd_joined and artisan_subcmd in cmd_joined:
                return True
        except Exception:
            continue

    return False


def normalize_url(url: str) -> str:
    return url.strip().rstrip("/")


def extract_host(url_or_host: str) -> str:
    raw = url_or_host.strip()
    if not raw:
        return ""
    if "://" not in raw:
        raw = f"http://{raw}"
    parsed = urlparse(raw)
    return (parsed.hostname or "").lower()


def extract_port(url_or_host: str, default_port: int | None = None) -> int | None:
    raw = url_or_host.strip()
    if not raw:
        return default_port
    if "://" not in raw:
        raw = f"http://{raw}"
    parsed = urlparse(raw)
    if parsed.port is not None:
        return parsed.port
    if parsed.scheme == "https":
        return 443
    if parsed.scheme == "http":
        return 80
    return default_port


def strip_nginx_comments(text: str) -> str:
    lines = []
    for line in text.splitlines():
        if "#" in line:
            line = line.split("#", 1)[0]
        lines.append(line)
    return "\n".join(lines)


def parse_size_to_bytes(raw: str) -> int | None:
    """Convierte tamaños tipo PHP/Nginx ('2M', '16m', '512K', '1G', '0') a bytes."""
    cleaned = raw.strip()
    if not cleaned:
        return None
    if cleaned == "0":
        return 0
    match = re.match(r"^(\d+)\s*([kmgKMG])?[bB]?$", cleaned)
    if not match:
        return None
    amount = int(match.group(1))
    unit = (match.group(2) or "").lower()
    multipliers = {"": 1, "k": 1024, "m": 1024 ** 2, "g": 1024 ** 3}
    return amount * multipliers[unit]


def parse_php_ini_directives(ini_path: str, keys: list[str]) -> dict[str, str]:
    """Lee directivas específicas de un archivo php.ini (última ocurrencia activa gana)."""
    found: dict[str, str] = {}
    if not os.path.isfile(ini_path) or not os.access(ini_path, os.R_OK):
        return found

    target_keys = {k.lower(): k for k in keys}
    try:
        with open(ini_path, "r", encoding="utf-8", errors="ignore") as fh:
            for raw_line in fh:
                line = raw_line.strip()
                if not line or line.startswith(";") or line.startswith("#") or line.startswith("["):
                    continue
                if "=" not in line:
                    continue
                key, raw_val = line.split("=", 1)
                key_norm = key.strip().lower()
                if key_norm not in target_keys:
                    continue
                val = re.split(r"[;#]", raw_val, maxsplit=1)[0].strip().strip('"').strip("'")
                found[target_keys[key_norm]] = val
    except OSError:
        return found

    return found


def make_check(
    label: str,
    status: str,
    actual: str,
    expected: str = "",
    detail: str = "",
) -> dict[str, str]:
    return {
        "label": label,
        "status": status,  # ok | warning | error
        "actual": actual,
        "expected": expected,
        "detail": detail,
    }


def section_status_from_checks(checks: list[dict[str, str]], service_active: bool | None = None) -> str:
    statuses = [c["status"] for c in checks]
    if "error" in statuses or service_active is False:
        return "error"
    if "warning" in statuses:
        return "warning"
    return "ok"


def inspect_nginx(
    nginx_dir: str,
    project_path: str,
    app_host: str,
    php_version: str,
    reverb_port: int,
    skip_systemd: bool,
) -> dict[str, Any]:
    enabled_dir = os.path.join(nginx_dir, "sites-enabled")
    available_dir = os.path.join(nginx_dir, "sites-available")
    expected_root = os.path.normpath(os.path.join(project_path, "public"))
    expected_sock = f"/run/php/php{php_version}-fpm.sock"
    service = check_systemd_service(["nginx"], skip=skip_systemd)
    checks: list[dict[str, str]] = []

    if not os.path.isdir(enabled_dir):
        checks.append(
            make_check(
                "Directorio sites-enabled",
                "error",
                "No encontrado",
                enabled_dir,
                "No existe el directorio de sitios habilitados de Nginx.",
            )
        )
        return {
            "id": "nginx",
            "title": "Nginx",
            "icon": "ki-route",
            "config_path": enabled_dir,
            "service": service,
            "status": "error",
            "checks": checks,
        }

    entries = sorted(os.listdir(enabled_dir))
    default_enabled = "default" in entries
    candidates: list[dict[str, Any]] = []

    for entry in entries:
        full_path = os.path.join(enabled_dir, entry)
        if not os.path.isfile(full_path):
            continue
        try:
            with open(full_path, "r", encoding="utf-8", errors="ignore") as fh:
                raw_content = fh.read()
        except OSError:
            continue

        clean = strip_nginx_comments(raw_content)
        root_match = re.search(r"\broot\s+([^;\s]+)\s*;", clean)
        server_name_match = re.search(r"\bserver_name\s+([^;]+);", clean)
        fastcgi_match = re.search(r"\bfastcgi_pass\s+([^;\s]+)\s*;", clean)
        body_size_match = re.search(r"\bclient_max_body_size\s+([^;\s]+)\s*;", clean)
        reverb_proxy_match = re.search(
            r"location\s+[^{]*\b(?:app|apps)\b[^{]*\{[^}]*proxy_pass\s+([^;\s]+)\s*;",
            clean,
            re.DOTALL,
        )

        root_val = os.path.normpath(root_match.group(1)) if root_match else ""
        server_names = server_name_match.group(1).split() if server_name_match else []
        fastcgi_val = fastcgi_match.group(1) if fastcgi_match else ""
        body_size_val = body_size_match.group(1) if body_size_match else ""
        reverb_proxy = reverb_proxy_match.group(1) if reverb_proxy_match else ""

        score = 0
        if root_val == expected_root:
            score += 10
        elif os.path.basename(project_path) in root_val:
            score += 5
        if app_host and app_host in [s.lower() for s in server_names]:
            score += 6
        if entry != "default":
            score += 2

        candidates.append(
            {
                "name": entry,
                "path": full_path,
                "is_symlink": os.path.islink(full_path),
                "target": os.path.realpath(full_path),
                "root": root_val,
                "server_names": server_names,
                "fastcgi_pass": fastcgi_val,
                "client_max_body_size": body_size_val,
                "reverb_proxy": reverb_proxy,
                "score": score,
            }
        )

    if not candidates:
        checks.append(
            make_check(
                "Sitio habilitado",
                "error",
                "Ninguno",
                f"{enabled_dir}/<sitio>",
                "No se encontraron archivos de configuración legibles en sites-enabled.",
            )
        )
        return {
            "id": "nginx",
            "title": "Nginx",
            "icon": "ki-route",
            "config_path": enabled_dir,
            "service": service,
            "status": "error",
            "checks": checks,
        }

    candidates.sort(key=lambda c: c["score"], reverse=True)
    site = candidates[0]
    config_path = site["target"] if site["is_symlink"] else site["path"]

    # 1. Symlink y sitio default
    if site["name"] == "default":
        checks.append(
            make_check(
                "Sitio habilitado",
                "warning",
                site["path"],
                f"Enlace en {enabled_dir} hacia {available_dir}/framedev",
                "Solo se detectó el sitio default activo.",
            )
        )
    elif default_enabled:
        checks.append(
            make_check(
                "Sitio habilitado",
                "warning",
                f"{site['name']} (default también activo)",
                "Sin sitio default en sites-enabled",
                "README recomienda eliminar /etc/nginx/sites-enabled/default.",
            )
        )
    else:
        checks.append(
            make_check(
                "Sitio habilitado",
                "ok",
                site["name"],
                f"Enlace activo hacia {available_dir}",
                f"Destino: {site['target']}" if site["is_symlink"] else "Archivo directo en sites-enabled.",
            )
        )

    # 2. Ruta root vs proyecto/public
    root_val = site["root"]
    if root_val == expected_root and os.path.isdir(root_val):
        checks.append(
            make_check(
                "Directiva root",
                "ok",
                root_val,
                expected_root,
                "Coincide exactamente con la carpeta public del proyecto.",
            )
        )
    else:
        checks.append(
            make_check(
                "Directiva root",
                "error",
                root_val or "No definida",
                expected_root,
                "La ruta root de Nginx no coincide con la instalación actual.",
            )
        )

    # 3. server_name vs APP_URL host
    server_names = site["server_names"]
    server_names_lower = [s.lower() for s in server_names]
    server_names_str = " ".join(server_names) if server_names else "No definido"
    if app_host and app_host in server_names_lower:
        checks.append(
            make_check(
                "Dominio / server_name",
                "ok",
                server_names_str,
                app_host,
                "Coincide con el host definido en APP_URL (.env).",
            )
        )
    elif "_" in server_names_lower:
        checks.append(
            make_check(
                "Dominio / server_name",
                "warning",
                server_names_str,
                app_host or "Dominio / IP del servidor",
                "Usa comodín '_' en lugar del dominio/IP exacto de APP_URL.",
            )
        )
    else:
        checks.append(
            make_check(
                "Dominio / server_name",
                "error",
                server_names_str,
                app_host or "APP_URL sin host",
                "El server_name de Nginx no coincide con el dominio/IP de APP_URL.",
            )
        )

    # 4. fastcgi_pass socket
    fastcgi_val = site["fastcgi_pass"]
    if fastcgi_val.startswith("unix:"):
        sock_path = fastcgi_val[5:]
        sock_exists = os.path.exists(sock_path)
        matches_php = f"php{php_version}-fpm" in sock_path
        if sock_exists and matches_php:
            checks.append(
                make_check(
                    "Socket PHP-FPM (fastcgi_pass)",
                    "ok",
                    sock_path,
                    expected_sock,
                    "Socket existente y coincide con la versión de PHP activa.",
                )
            )
        elif sock_exists:
            checks.append(
                make_check(
                    "Socket PHP-FPM (fastcgi_pass)",
                    "warning",
                    sock_path,
                    expected_sock,
                    "El socket existe pero difiere de la versión PHP en ejecución.",
                )
            )
        else:
            checks.append(
                make_check(
                    "Socket PHP-FPM (fastcgi_pass)",
                    "error",
                    sock_path,
                    expected_sock,
                    "El socket configurado en fastcgi_pass no existe en el servidor.",
                )
            )
    elif fastcgi_val:
        checks.append(
            make_check(
                "Socket PHP-FPM (fastcgi_pass)",
                "warning",
                fastcgi_val,
                f"unix:{expected_sock}",
                "Usa upstream distinto al socket unix estándar de PHP-FPM.",
            )
        )
    else:
        checks.append(
            make_check(
                "Socket PHP-FPM (fastcgi_pass)",
                "error",
                "No definido",
                f"unix:{expected_sock}",
                "No se detectó directiva fastcgi_pass en el vhost.",
            )
        )

    # 5. Proxy Reverb WebSockets
    reverb_proxy = site["reverb_proxy"]
    if reverb_proxy:
        proxy_port = extract_port(reverb_proxy)
        if proxy_port == reverb_port:
            checks.append(
                make_check(
                    "Proxy WebSockets (Reverb)",
                    "ok",
                    reverb_proxy,
                    f"Puerto {reverb_port}",
                    "Bloque /(app|apps)/ apunta al puerto configurado para Reverb.",
                )
            )
        else:
            checks.append(
                make_check(
                    "Proxy WebSockets (Reverb)",
                    "warning",
                    reverb_proxy,
                    f"Puerto {reverb_port}",
                    "El puerto del proxy Reverb en Nginx difiere de REVERB_PORT en .env.",
                )
            )
    else:
        checks.append(
            make_check(
                "Proxy WebSockets (Reverb)",
                "warning",
                "No configurado",
                f"proxy_pass http://127.0.0.1:{reverb_port}",
                "No se encontró bloque location para /(app|apps)/ en Nginx.",
            )
        )

    # 6. Límite de carga (client_max_body_size) en vhost o nginx.conf
    client_max_body_size = site.get("client_max_body_size", "")
    body_size_source = "vhost"
    if not client_max_body_size:
        nginx_main_conf = os.path.join(nginx_dir, "nginx.conf")
        if os.path.isfile(nginx_main_conf) and os.access(nginx_main_conf, os.R_OK):
            try:
                with open(nginx_main_conf, "r", encoding="utf-8", errors="ignore") as fh:
                    main_clean = strip_nginx_comments(fh.read())
                m_body = re.search(r"\bclient_max_body_size\s+([^;\s]+)\s*;", main_clean)
                if m_body:
                    client_max_body_size = m_body.group(1)
                    body_size_source = "nginx.conf"
            except OSError:
                pass

    body_size_bytes = parse_size_to_bytes(client_max_body_size) if client_max_body_size else None
    min_recommended_nginx_bytes = 10 * 1024 * 1024  # 10M

    if client_max_body_size and body_size_bytes is not None:
        if body_size_bytes == 0 or body_size_bytes >= min_recommended_nginx_bytes:
            checks.append(
                make_check(
                    "Límite de carga (client_max_body_size)",
                    "ok",
                    f"{client_max_body_size} ({body_size_source})",
                    "≥ 10M (sugerido 16M)",
                    "Límite explícito en Nginx acorde a cargas de imágenes y documentos (README §5).",
                )
            )
        else:
            checks.append(
                make_check(
                    "Límite de carga (client_max_body_size)",
                    "warning",
                    f"{client_max_body_size} ({body_size_source})",
                    "≥ 10M (sugerido 16M)",
                    "Valor inferior al sugerido; puede provocar errores 413 Request Entity Too Large.",
                )
            )
    else:
        checks.append(
            make_check(
                "Límite de carga (client_max_body_size)",
                "warning",
                "1M (por defecto de Nginx)",
                "client_max_body_size 16M;",
                "No definido explícitamente en el vhost ni en nginx.conf; Nginx limita a 1M por defecto.",
            )
        )

    return {
        "id": "nginx",
        "title": "Nginx",
        "icon": "ki-route",
        "config_path": config_path,
        "service": service,
        "status": section_status_from_checks(checks, service["active"]),
        "checks": checks,
        "meta": {
            "client_max_body_size": client_max_body_size or "1M",
            "client_max_body_size_bytes": body_size_bytes if body_size_bytes is not None else 1024 * 1024,
        },
    }


def inspect_supervisor(
    supervisor_dir: str,
    project_path: str,
    skip_systemd: bool,
    skip_proc: bool,
) -> dict[str, Any]:
    service = check_systemd_service(["supervisor", "supervisord"], skip=skip_systemd)
    checks: list[dict[str, str]] = []
    expected_artisan = os.path.normpath(os.path.join(project_path, "artisan"))
    expected_logs_dir = os.path.normpath(os.path.join(project_path, "storage", "logs"))

    if not os.path.isdir(supervisor_dir):
        checks.append(
            make_check(
                "Directorio conf.d",
                "error",
                "No encontrado",
                supervisor_dir,
                "No existe el directorio de configuración de Supervisor.",
            )
        )
        return {
            "id": "supervisor",
            "title": "Supervisor (Horizon & Reverb)",
            "icon": "ki-setting-3",
            "config_path": supervisor_dir,
            "service": service,
            "status": "error",
            "checks": checks,
        }

    programs: dict[str, dict[str, str]] = {}
    for conf_file in sorted(glob.glob(os.path.join(supervisor_dir, "*.conf"))):
        parser = configparser.ConfigParser(interpolation=None)
        try:
            parser.read(conf_file, encoding="utf-8")
        except Exception:
            continue
        for sec in parser.sections():
            if sec.startswith("program:"):
                prog_name = sec.split(":", 1)[1].strip()
                programs[prog_name] = {
                    "file": conf_file,
                    "command": parser.get(sec, "command", fallback="").strip(),
                    "stdout_logfile": parser.get(sec, "stdout_logfile", fallback="").strip(),
                    "autostart": parser.get(sec, "autostart", fallback="").strip().lower(),
                    "autorestart": parser.get(sec, "autorestart", fallback="").strip().lower(),
                    "user": parser.get(sec, "user", fallback="").strip(),
                }

    targets = [
        ("horizon", "Horizon", "horizon", "horizon.log"),
        ("reverb", "Reverb", "reverb:start", "reverb.log"),
    ]

    for prog_key, label, subcmd, default_log in targets:
        expected_cmd = f"php {expected_artisan} {subcmd}"
        expected_log = os.path.join(expected_logs_dir, default_log)

        prog = programs.get(prog_key)
        if not prog:
            # Buscar coincidencia parcial (p.ej. framedev-horizon)
            for name, data in programs.items():
                if prog_key in name.lower() or subcmd in data.get("command", ""):
                    prog = data
                    break

        if not prog:
            checks.append(
                make_check(
                    f"{label} — Configuración",
                    "error",
                    "No configurado",
                    f"{supervisor_dir}/{prog_key}.conf",
                    f"No se encontró [program:{prog_key}] en Supervisor.",
                )
            )
            continue

        cmd = prog["command"]
        cmd_ok = expected_artisan in cmd and subcmd in cmd
        restart_ok = prog["autostart"] == "true" and prog["autorestart"] == "true"

        if cmd_ok and restart_ok:
            checks.append(
                make_check(
                    f"{label} — Ruta command",
                    "ok",
                    cmd,
                    expected_cmd,
                    f"Archivo: {os.path.basename(prog['file'])} · usuario: {prog['user'] or 'default'}",
                )
            )
        elif cmd_ok:
            checks.append(
                make_check(
                    f"{label} — Ruta command",
                    "warning",
                    cmd,
                    expected_cmd,
                    "Ruta correcta, pero autostart/autorestart no están ambos en true.",
                )
            )
        else:
            checks.append(
                make_check(
                    f"{label} — Ruta command",
                    "error",
                    cmd or "Vacío",
                    expected_cmd,
                    "El comando en Supervisor apunta a otra ruta de instalación.",
                )
            )

        log_path = os.path.normpath(prog["stdout_logfile"]) if prog["stdout_logfile"] else ""
        log_parent = os.path.dirname(log_path) if log_path else ""
        if log_path.startswith(expected_logs_dir + os.sep) and os.path.isdir(log_parent):
            checks.append(
                make_check(
                    f"{label} — Ruta log",
                    "ok",
                    log_path,
                    expected_log,
                    "El archivo de salida apunta al directorio storage/logs del proyecto.",
                )
            )
        else:
            checks.append(
                make_check(
                    f"{label} — Ruta log",
                    "error" if log_path else "warning",
                    log_path or "No definido",
                    expected_log,
                    "stdout_logfile no apunta a storage/logs del proyecto actual.",
                )
            )

        running = is_artisan_process_running(project_path, subcmd, skip=skip_proc)
        if running is True:
            checks.append(
                make_check(
                    f"{label} — Proceso activo",
                    "ok",
                    "En ejecución",
                    f"artisan {subcmd}",
                    "Proceso detectado en ejecución para esta ruta de instalación.",
                )
            )
        elif running is False:
            checks.append(
                make_check(
                    f"{label} — Proceso activo",
                    "warning",
                    "No detectado",
                    f"artisan {subcmd}",
                    "No se detectó un proceso PHP activo ejecutando este comando.",
                )
            )

    return {
        "id": "supervisor",
        "title": "Supervisor (Horizon & Reverb)",
        "icon": "ki-setting-3",
        "config_path": supervisor_dir,
        "service": service,
        "status": section_status_from_checks(checks, service["active"]),
        "checks": checks,
    }


def inspect_minio(
    minio_env_path: str,
    mc_path: str,
    env: dict[str, str],
    skip_systemd: bool,
) -> dict[str, Any]:
    service = check_systemd_service(["minio"], skip=skip_systemd)
    checks: list[dict[str, str]] = []

    aws_endpoint = normalize_url(env.get("AWS_ENDPOINT", ""))
    aws_url = normalize_url(env.get("AWS_URL", ""))
    aws_bucket = env.get("AWS_BUCKET", "").strip()
    fs_disk = env.get("FILESYSTEM_DISK", "").strip()
    path_style = env.get("AWS_USE_PATH_STYLE_ENDPOINT", "").strip().lower()
    aws_key = env.get("AWS_ACCESS_KEY_ID", "").strip()

    if not os.path.isfile(minio_env_path) or not os.access(minio_env_path, os.R_OK):
        checks.append(
            make_check(
                "Archivo de configuración",
                "warning",
                "No accesible o remoto",
                minio_env_path,
                "No se pudo leer /etc/default/minio (puede estar en un servidor remoto).",
            )
        )
        minio_env: dict[str, str] = {}
    else:
        minio_env, _ = parse_env_file(minio_env_path)
        checks.append(
            make_check(
                "Archivo de configuración",
                "ok",
                minio_env_path,
                minio_env_path,
                "Archivo /etc/default/minio legible.",
            )
        )

    # 1. Volumen MINIO_VOLUMES
    volumes = minio_env.get("MINIO_VOLUMES", "").strip()
    if volumes:
        vol_paths = volumes.split()
        first_vol = vol_paths[0]
        if os.path.exists(first_vol):
            try:
                st = os.stat(first_vol)
                mode = oct(stat.S_IMODE(st.st_mode))[2:]
                owner = pwd.getpwuid(st.st_uid).pw_name
                group = grp.getgrgid(st.st_gid).gr_name
                perm_detail = f"Permisos: {mode} ({owner}:{group})"
            except Exception:
                perm_detail = "Directorio existente en el servidor."
            checks.append(
                make_check(
                    "Volumen de datos (MINIO_VOLUMES)",
                    "ok",
                    volumes,
                    volumes,
                    perm_detail,
                )
            )
        else:
            checks.append(
                make_check(
                    "Volumen de datos (MINIO_VOLUMES)",
                    "error",
                    volumes,
                    "Directorio existente (ej. /mnt/data)",
                    "La ruta configurada en MINIO_VOLUMES no existe en el sistema.",
                )
            )
    elif minio_env:
        checks.append(
            make_check(
                "Volumen de datos (MINIO_VOLUMES)",
                "error",
                "No definido",
                "/mnt/data",
                "Falta MINIO_VOLUMES en /etc/default/minio.",
            )
        )

    # 2. MINIO_SERVER_URL vs AWS_ENDPOINT (.env)
    minio_server_url = normalize_url(minio_env.get("MINIO_SERVER_URL", ""))
    if minio_server_url and aws_endpoint:
        if minio_server_url == aws_endpoint:
            checks.append(
                make_check(
                    "MINIO_SERVER_URL vs AWS_ENDPOINT",
                    "ok",
                    aws_endpoint,
                    minio_server_url,
                    "La URL de MinIO coincide exactamente con AWS_ENDPOINT en .env.",
                )
            )
        else:
            checks.append(
                make_check(
                    "MINIO_SERVER_URL vs AWS_ENDPOINT",
                    "error",
                    f".env: {aws_endpoint}",
                    f"minio: {minio_server_url}",
                    "AWS_ENDPOINT en .env difiere de MINIO_SERVER_URL en /etc/default/minio.",
                )
            )
    elif aws_endpoint:
        checks.append(
            make_check(
                "Endpoint S3 (.env)",
                "ok",
                aws_endpoint,
                "AWS_ENDPOINT",
                "Configurado en .env (sin MINIO_SERVER_URL local para comparar).",
            )
        )
    else:
        checks.append(
            make_check(
                "MINIO_SERVER_URL vs AWS_ENDPOINT",
                "error",
                "No definido en .env",
                minio_server_url or "http://<host>:9000",
                "Falta AWS_ENDPOINT en .env.",
            )
        )

    # 3. Puertos MINIO_OPTS y usuario root (sin exponer contraseñas)
    minio_opts = minio_env.get("MINIO_OPTS", "")
    if minio_opts:
        api_match = re.search(r"--address\s+[^:\s]*:(\d+)", minio_opts)
        console_match = re.search(r"--console-address\s+[^:\s]*:(\d+)", minio_opts)
        api_port = int(api_match.group(1)) if api_match else None
        console_port = int(console_match.group(1)) if console_match else None
        env_port = extract_port(aws_endpoint, 9000)

        if api_port is not None and env_port == api_port:
            detail_parts = [f"API :{api_port}"]
            if console_port:
                detail_parts.append(f"Consola :{console_port}")
            minio_user = minio_env.get("MINIO_ROOT_USER", "").strip()
            if minio_user and aws_key:
                if minio_user == aws_key:
                    detail_parts.append("Usuario S3 coincide")
                else:
                    detail_parts.append("Usuario S3 difiere")
            checks.append(
                make_check(
                    "Puertos MinIO (MINIO_OPTS)",
                    "ok" if (not minio_user or not aws_key or minio_user == aws_key) else "warning",
                    " · ".join(detail_parts),
                    f"Puerto API :{env_port}",
                    "Puertos coherentes con AWS_ENDPOINT en .env.",
                )
            )
        else:
            checks.append(
                make_check(
                    "Puertos MinIO (MINIO_OPTS)",
                    "error",
                    minio_opts,
                    f"--address :{env_port}",
                    "El puerto API en MINIO_OPTS no coincide con el puerto de AWS_ENDPOINT.",
                )
            )

    # 4. AWS_URL, Bucket, FILESYSTEM_DISK y Path-Style
    expected_aws_url = f"{aws_endpoint}/{aws_bucket}" if aws_endpoint and aws_bucket else ""
    s3_ok = (
        fs_disk == "s3"
        and path_style == "true"
        and bool(aws_bucket)
        and (not expected_aws_url or aws_url == expected_aws_url)
    )
    if s3_ok:
        checks.append(
            make_check(
                "Bucket y AWS_URL (.env)",
                "ok",
                f"{aws_bucket} (disk={fs_disk}, path-style=true)",
                expected_aws_url,
                f"AWS_URL: {aws_url}",
            )
        )
    else:
        reasons = []
        if fs_disk != "s3":
            reasons.append(f"FILESYSTEM_DISK={fs_disk or 'vacío'} (esperado s3)")
        if path_style != "true":
            reasons.append("AWS_USE_PATH_STYLE_ENDPOINT debe ser true")
        if expected_aws_url and aws_url != expected_aws_url:
            reasons.append(f"AWS_URL ({aws_url or 'vacío'}) != {expected_aws_url}")
        checks.append(
            make_check(
                "Bucket y AWS_URL (.env)",
                "warning" if aws_bucket else "error",
                aws_url or "Incompleto",
                expected_aws_url or "FILESYSTEM_DISK=s3",
                "; ".join(reasons) or "Revisar variables AWS_* en .env.",
            )
        )

    # 5. Cliente mc
    if os.path.isfile(mc_path) and os.access(mc_path, os.X_OK):
        checks.append(
            make_check(
                "Cliente MinIO (mc)",
                "ok",
                mc_path,
                mc_path,
                "Binario instalado y ejecutable.",
            )
        )
    else:
        checks.append(
            make_check(
                "Cliente MinIO (mc)",
                "warning",
                "No encontrado",
                mc_path,
                "Utilería mc recomendada en README §10 no detectada en /usr/local/bin/mc.",
            )
        )

    return {
        "id": "minio",
        "title": "MinIO & Almacenamiento S3",
        "icon": "ki-cloud",
        "config_path": minio_env_path,
        "service": service,
        "status": section_status_from_checks(checks, service["active"]),
        "checks": checks,
    }


def inspect_runtime_and_domain(
    project_path: str,
    env: dict[str, str],
    duplicate_env_keys: list[str],
    app_host: str,
    php_version: str,
    php_fpm_ini_path: str,
    mongod_conf_path: str,
    mariadb_conf_path: str,
    nginx_section: dict[str, Any],
    skip_systemd: bool,
) -> dict[str, Any]:
    checks: list[dict[str, str]] = []

    # 1. Coherencia de dominio/IP entre APP_URL, Reverb y MinIO
    reverb_host = extract_host(env.get("REVERB_HOST", ""))
    vite_reverb_host = extract_host(env.get("VITE_REVERB_HOST", ""))
    aws_host = extract_host(env.get("AWS_ENDPOINT", ""))

    mismatches = []
    if app_host:
        if reverb_host and reverb_host != app_host:
            mismatches.append(f"REVERB_HOST={reverb_host}")
        if vite_reverb_host and vite_reverb_host != app_host:
            mismatches.append(f"VITE_REVERB_HOST={vite_reverb_host}")
        if aws_host and aws_host != app_host:
            mismatches.append(f"AWS_ENDPOINT host={aws_host}")

    if not app_host:
        checks.append(
            make_check(
                "Dominio / Host (.env)",
                "error",
                "APP_URL sin host",
                "Dominio o IP válida",
                "Configure APP_URL en .env.",
            )
        )
    elif not mismatches:
        checks.append(
            make_check(
                "Coherencia de Dominio / Host",
                "ok",
                app_host,
                app_host,
                "APP_URL, REVERB_HOST, VITE_REVERB_HOST y AWS_ENDPOINT coinciden en el mismo host.",
            )
        )
    else:
        checks.append(
            make_check(
                "Coherencia de Dominio / Host",
                "warning",
                f"APP_URL={app_host}",
                app_host,
                f"Hosts distintos detectados (válido solo en topología distribuida): {', '.join(mismatches)}.",
            )
        )

    # 2. PHP-FPM servicio + socket
    fpm_service = check_systemd_service([f"php{php_version}-fpm"], skip=skip_systemd)
    fpm_sock = f"/run/php/php{php_version}-fpm.sock"
    sock_ok = os.path.exists(fpm_sock)
    checks.append(
        make_check(
            f"PHP {php_version}-FPM",
            "ok" if (fpm_service["active"] and sock_ok) else "error",
            f"{fpm_service['status_label']} · {fpm_sock}" if sock_ok else f"{fpm_service['status_label']} (sin socket)",
            fpm_sock,
            "Servicio PHP-FPM y socket Unix operativos." if (fpm_service["active"] and sock_ok) else "Revise el servicio php-fpm y su socket.",
        )
    )

    # 2b. Límites de carga en PHP-FPM (upload_max_filesize / post_max_size)
    if os.path.isfile(php_fpm_ini_path) and os.access(php_fpm_ini_path, os.R_OK):
        php_limits = parse_php_ini_directives(php_fpm_ini_path, ["upload_max_filesize", "post_max_size"])
        upload_raw = php_limits.get("upload_max_filesize", "2M")
        post_raw = php_limits.get("post_max_size", "8M")
        upload_bytes = parse_size_to_bytes(upload_raw)
        post_bytes = parse_size_to_bytes(post_raw)

        nginx_meta = nginx_section.get("meta") if isinstance(nginx_section, dict) else None
        nginx_body_raw = nginx_meta.get("client_max_body_size", "") if isinstance(nginx_meta, dict) else ""
        nginx_body_bytes = nginx_meta.get("client_max_body_size_bytes") if isinstance(nginx_meta, dict) else None

        limit_warnings: list[str] = []
        if upload_bytes is not None and post_bytes is not None and post_bytes != 0 and upload_bytes > post_bytes:
            limit_warnings.append("post_max_size debe ser mayor o igual a upload_max_filesize")
        if (
            post_bytes is not None
            and isinstance(nginx_body_bytes, int)
            and nginx_body_bytes > 0
            and post_bytes > nginx_body_bytes
        ):
            limit_warnings.append(f"post_max_size ({post_raw}) supera client_max_body_size de Nginx ({nginx_body_raw})")
        if upload_bytes is not None and upload_bytes < 5 * 1024 * 1024:
            limit_warnings.append(f"upload_max_filesize ({upload_raw}) está por debajo del sugerido (≥ 5M–10M según reglas de negocio)")

        checks.append(
            make_check(
                f"Límites de carga PHP ({php_version}-FPM)",
                "ok" if not limit_warnings else "warning",
                f"upload_max_filesize = {upload_raw} · post_max_size = {post_raw}",
                "upload_max_filesize = 10M · post_max_size = 12M (sugerido, README §4)",
                f"Archivo: {php_fpm_ini_path} · Coherente con client_max_body_size ({nginx_body_raw or 'N/A'}) de Nginx."
                if not limit_warnings
                else f"Archivo: {php_fpm_ini_path} · " + "; ".join(limit_warnings) + ".",
            )
        )
    else:
        checks.append(
            make_check(
                f"Límites de carga PHP ({php_version}-FPM)",
                "warning",
                "php.ini no accesible",
                php_fpm_ini_path,
                "No se pudo leer el archivo php.ini de PHP-FPM para verificar upload_max_filesize y post_max_size.",
            )
        )

    # 3. MongoDB (/etc/mongod.conf + servicio)
    mongo_service = check_systemd_service(["mongod"], skip=skip_systemd)
    mongo_env_port = env.get("DB_MONGO_PORT", "").strip()
    if not mongo_env_port and env.get("MONGODB_DSN"):
        parsed_dsn_port = extract_port(env["MONGODB_DSN"], 27017)
        mongo_env_port = str(parsed_dsn_port or 27017)
    mongo_env_port = mongo_env_port or "27017"

    if os.path.isfile(mongod_conf_path) and os.access(mongod_conf_path, os.R_OK):
        with open(mongod_conf_path, "r", encoding="utf-8", errors="ignore") as fh:
            mconf = fh.read()
        m_port = re.search(r"^\s*port:\s*(\d+)", mconf, re.MULTILINE)
        m_dbpath = re.search(r"^\s*dbPath:\s*(\S+)", mconf, re.MULTILINE)
        conf_port = m_port.group(1) if m_port else "27017"
        conf_dbpath = m_dbpath.group(1) if m_dbpath else ""
        port_match = conf_port == mongo_env_port
        dbpath_ok = not conf_dbpath or os.path.exists(conf_dbpath)
        checks.append(
            make_check(
                "MongoDB (/etc/mongod.conf)",
                "ok" if (mongo_service["active"] and port_match and dbpath_ok) else ("warning" if mongo_service["active"] else "error"),
                f"{mongo_service['status_label']} · puerto {conf_port}",
                f"puerto {mongo_env_port}",
                f"dbPath: {conf_dbpath or 'default'}" + ("" if port_match else " · El puerto difiere del configurado en .env."),
            )
        )
    else:
        checks.append(
            make_check(
                "MongoDB (/etc/mongod.conf)",
                "warning" if mongo_service["active"] else "error",
                f"{mongo_service['status_label']} (conf no local)",
                mongod_conf_path,
                "No se encontró /etc/mongod.conf local (puede operar en servidor remoto).",
            )
        )

    # 4. MariaDB (50-server.cnf + servicio)
    mariadb_service = check_systemd_service(["mariadb", "mysql"], skip=skip_systemd)
    db_port = env.get("DB_PORT", "3306").strip() or "3306"
    if os.path.isfile(mariadb_conf_path) and os.access(mariadb_conf_path, os.R_OK):
        with open(mariadb_conf_path, "r", encoding="utf-8", errors="ignore") as fh:
            myconf = fh.read()
        p_match = re.search(r"^\s*port\s*=\s*(\d+)", myconf, re.MULTILINE)
        b_match = re.search(r"^\s*bind-address\s*=\s*(\S+)", myconf, re.MULTILINE)
        conf_port = p_match.group(1) if p_match else "3306"
        bind_addr = b_match.group(1) if b_match else "default"
        port_match = conf_port == db_port
        checks.append(
            make_check(
                "MariaDB (50-server.cnf)",
                "ok" if (mariadb_service["active"] and port_match) else ("warning" if mariadb_service["active"] else "error"),
                f"{mariadb_service['status_label']} · puerto {conf_port} ({bind_addr})",
                f"puerto {db_port}",
                "Configuración local coherente con DB_PORT." if port_match else "El puerto difiere de DB_PORT en .env.",
            )
        )
    else:
        checks.append(
            make_check(
                "MariaDB",
                "warning" if mariadb_service["active"] else "error",
                f"{mariadb_service['status_label']} (conf no local)",
                mariadb_conf_path,
                "No se encontró configuración local de MariaDB.",
            )
        )

    # 5. Redis servicio
    redis_service = check_systemd_service(["redis-server", "redis"], skip=skip_systemd)
    redis_host = env.get("REDIS_HOST", "127.0.0.1")
    redis_port = env.get("REDIS_PORT", "6379")
    checks.append(
        make_check(
            "Redis",
            "ok" if redis_service["active"] else "error",
            f"{redis_service['status_label']} · {redis_host}:{redis_port}",
            "active",
            "Servicio Redis activo para sesiones, caché y colas Horizon.",
        )
    )

    # 6. Permisos del proyecto (.env 640, storage y bootstrap/cache escribibles)
    env_path = os.path.join(project_path, ".env")
    storage_path = os.path.join(project_path, "storage")
    cache_path = os.path.join(project_path, "bootstrap", "cache")
    perm_issues: list[str] = []
    env_mode_str = "N/A"
    if os.path.isfile(env_path):
        st = os.stat(env_path)
        mode_bits = stat.S_IMODE(st.st_mode)
        env_mode_str = oct(mode_bits)[2:]
        if mode_bits & stat.S_IROTH:
            perm_issues.append(f".env legible por otros ({env_mode_str}, esperado 640)")
    else:
        perm_issues.append(".env no encontrado")

    if not os.access(storage_path, os.W_OK):
        perm_issues.append("storage/ sin permiso de escritura")
    if not os.access(cache_path, os.W_OK):
        perm_issues.append("bootstrap/cache/ sin permiso de escritura")

    # Claves duplicadas relevantes en .env (informativo/advertencia si difieren)
    relevant_dups = [k for k in duplicate_env_keys if k in ("FILESYSTEM_DISK", "AWS_BUCKET", "AWS_ENDPOINT", "AWS_URL", "APP_URL")]
    if not perm_issues and not relevant_dups:
        checks.append(
            make_check(
                "Permisos e higiene de .env",
                "ok",
                f".env ({env_mode_str}) · storage/cache OK",
                ".env 640 · storage/cache 775",
                "Cumple con la guía de permisos del README (§8 y §14).",
            )
        )
    elif perm_issues:
        checks.append(
            make_check(
                "Permisos e higiene de .env",
                "error",
                f".env ({env_mode_str})",
                ".env 640 · storage/cache escribibles",
                "; ".join(perm_issues),
            )
        )
    else:
        checks.append(
            make_check(
                "Permisos e higiene de .env",
                "warning",
                f".env ({env_mode_str}) · claves duplicadas",
                "Sin claves duplicadas en .env",
                f"Claves repetidas en .env (prevalece la última): {', '.join(relevant_dups)}.",
            )
        )

    overall_active = fpm_service["active"] and mongo_service["active"] and mariadb_service["active"] and redis_service["active"]
    return {
        "id": "runtime_services",
        "title": "Servicios Base, Dominio y Permisos",
        "icon": "ki-shield-tick",
        "config_path": os.path.join(project_path, ".env"),
        "service": {
            "name": "stack-core",
            "active": overall_active,
            "state": "active" if overall_active else "degraded",
            "status_label": "Operativo" if overall_active else "Revisar",
        },
        "status": section_status_from_checks(checks, overall_active),
        "checks": checks,
    }


def run_inspection(args: argparse.Namespace) -> dict[str, Any]:
    project_path = os.path.realpath(args.project_path)
    env_path = os.path.join(project_path, ".env")
    env, duplicate_keys = parse_env_file(env_path)

    app_url = env.get("APP_URL", "")
    app_host = extract_host(app_url)
    reverb_port_raw = env.get("REVERB_PORT", env.get("VITE_REVERB_PORT", "8080"))
    try:
        reverb_port = int(reverb_port_raw)
    except ValueError:
        reverb_port = 8080

    nginx_sec = inspect_nginx(
        nginx_dir=args.nginx_dir,
        project_path=project_path,
        app_host=app_host,
        php_version=args.php_version,
        reverb_port=reverb_port,
        skip_systemd=args.skip_systemd,
    )
    supervisor_sec = inspect_supervisor(
        supervisor_dir=args.supervisor_dir,
        project_path=project_path,
        skip_systemd=args.skip_systemd,
        skip_proc=args.skip_proc,
    )
    minio_sec = inspect_minio(
        minio_env_path=args.minio_env,
        mc_path=args.mc_path,
        env=env,
        skip_systemd=args.skip_systemd,
    )
    php_fpm_ini_path = args.php_fpm_ini or f"/etc/php/{args.php_version}/fpm/php.ini"
    runtime_sec = inspect_runtime_and_domain(
        project_path=project_path,
        env=env,
        duplicate_env_keys=duplicate_keys,
        app_host=app_host,
        php_version=args.php_version,
        php_fpm_ini_path=php_fpm_ini_path,
        mongod_conf_path=args.mongod_conf,
        mariadb_conf_path=args.mariadb_conf,
        nginx_section=nginx_sec,
        skip_systemd=args.skip_systemd,
    )

    sections = [nginx_sec, supervisor_sec, minio_sec, runtime_sec]

    ok_count = 0
    warn_count = 0
    err_count = 0
    for sec in sections:
        for chk in sec["checks"]:
            if chk["status"] == "ok":
                ok_count += 1
            elif chk["status"] == "warning":
                warn_count += 1
            else:
                err_count += 1

    overall = "error" if err_count > 0 else ("warning" if warn_count > 0 else "ok")

    return {
        "available": True,
        "error": None,
        "context": {
            "project_path": project_path,
            "public_path": os.path.join(project_path, "public"),
            "app_url": app_url or "-",
            "app_host": app_host or "-",
            "php_version": args.php_version,
            "checked_at": datetime.datetime.now().strftime("%d/%m/%Y %H:%M:%S"),
        },
        "summary": {
            "total": ok_count + warn_count + err_count,
            "ok": ok_count,
            "warning": warn_count,
            "error": err_count,
            "status": overall,
        },
        "sections": sections,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description="Auditor de archivos de configuración del framework.")
    parser.add_argument("--project-path", default=os.getcwd(), help="Ruta raíz del proyecto Laravel.")
    parser.add_argument("--php-version", default="8.4", help="Versión PHP major.minor (ej. 8.4).")
    parser.add_argument("--php-fpm-ini", default="", help="Ruta a php.ini de PHP-FPM (por defecto /etc/php/{ver}/fpm/php.ini).")
    parser.add_argument("--nginx-dir", default="/etc/nginx", help="Directorio base de Nginx.")
    parser.add_argument("--supervisor-dir", default="/etc/supervisor/conf.d", help="Directorio conf.d de Supervisor.")
    parser.add_argument("--minio-env", default="/etc/default/minio", help="Ruta al archivo de entorno de MinIO.")
    parser.add_argument("--mc-path", default="/usr/local/bin/mc", help="Ruta al binario cliente mc de MinIO.")
    parser.add_argument("--mongod-conf", default="/etc/mongod.conf", help="Ruta a mongod.conf.")
    parser.add_argument("--mariadb-conf", default="/etc/mysql/mariadb.conf.d/50-server.cnf", help="Ruta a 50-server.cnf de MariaDB.")
    parser.add_argument("--skip-systemd", action="store_true", help="Omitir comprobaciones systemctl (útil en pruebas).")
    parser.add_argument("--skip-proc", action="store_true", help="Omitir escaneo de /proc (útil en pruebas).")
    args = parser.parse_args()

    result = run_inspection(args)
    print(json.dumps(result, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
