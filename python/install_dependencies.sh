#!/bin/bash

# Asegurar que el script se detenga si hay errores
set -e

echo "Iniciando instalación de dependencias de Python a nivel de sistema..."

# Actualizar índices de paquetes
sudo apt update

# Instalar Python, Pip y Graphviz (binario del sistema)
sudo apt install -y python3 python3-pip graphviz

# Instalar las librerías de Python utilizando los paquetes de Debian/Ubuntu
# Es preferible usar 'python3-package' en lugar de 'pip install' cuando se instala globalmente
# para evitar conflictos con el gestor de paquetes del sistema.
sudo apt install -y \
    python3-pathspec \
    python3-graphviz \
    python3-pyparsing

echo "Instalación completada con éxito."