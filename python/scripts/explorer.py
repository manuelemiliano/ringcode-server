import os
import sys
import json

def analyze_laravel(path):
    # Diccionario para guardar lo que encontremos
    stats = {
        "controllers": 0,
        "models": 0,
        "migrations": 0,
        "total_files": 0
    }

    # Recorrido básico por el árbol de directorios
    for root, dirs, files in os.walk(path):
        # Evitar entrar en carpetas pesadas o irrelevantes
        if 'vendor' in root or 'node_modules' in root or '.git' in root:
            continue
            
        for file in files:
            if file.endswith('.php'):
                stats["total_files"] += 1
                if 'Http/Controllers' in root: stats["controllers"] += 1
                if 'Models' in root: stats["models"] += 1
                if 'migrations' in root: stats["migrations"] += 1

    return stats

if __name__ == "__main__":
    # Recibimos la ruta absoluta del proyecto desde Laravel
    project_path = sys.argv[1]
    result = analyze_laravel(project_path)
    
    # IMPORTANTE: Devolvemos JSON para que Laravel lo procese fácil
    print(json.dumps(result))