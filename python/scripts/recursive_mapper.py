import os
import re
import sys
import json
from graphviz import Digraph

def find_controller_file(project_path, controller_name):
    """Busca el archivo de un controlador en cualquier subcarpeta de app/Http/Controllers"""
    search_path = os.path.join(project_path, 'app/Http/Controllers')
    for root, _, files in os.walk(search_path):
        if f"{controller_name}.php" in files:
            return os.path.join(root, f"{controller_name}.php")
    return None

def parse_project_recursive(project_path):
    routes_file = os.path.join(project_path, 'routes/web.php')
    dot = Digraph(comment='Arquitectura Recursiva Framedev', format='png')
    dot.attr(rankdir='LR', splines='ortho')

    with open(routes_file, 'r') as f:
        content = f.read()

    # Regex para capturar la definición de la ruta
    pattern = r"Route::(get|post|put|delete)\('([^']+)',\s*\[([a-zA-Z0-9\\]+)::class,\s*'([a-zA-Z0-9]+)'\]\)(?:->middleware\('([^']+)'\))?"
    matches = re.findall(pattern, content)

    for http_method, route, controller_raw, method, middleware in matches:
        # Limpiamos el nombre del controlador (por si viene con Namespace)
        controller_name = controller_raw.split('\\')[-1]
        
        # 1. Crear nodo de Ruta
        color = 'green' if http_method == 'get' else 'orange'
        dot.node(route, f"{http_method.upper()} {route}\n({middleware or 'público'})", shape='box', color=color)

        # 2. Buscar el archivo del controlador de forma recursiva
        file_path = find_controller_file(project_path, controller_name)
        
        if file_path:
            dot.node(controller_name, f"{controller_name}\n@{method}", shape='ellipse', color='blue')
            dot.edge(route, controller_name)

            # 3. Proactividad: Buscar modelos usados en ese controlador específico
            with open(file_path, 'r') as cp:
                c_content = cp.read()
                models = re.findall(r"use App\\Models\\([a-zA-Z0-9]+);", c_content)
                for model in models:
                    dot.node(model, f"Modelo: {model}", shape='database', color='purple')
                    dot.edge(controller_name, model)

    output_path = os.path.join(project_path, 'storage/app/public/full_architecture_map')
    dot.render(output_path, cleanup=True)
    return "/storage/full_architecture_map.png"

if __name__ == "__main__":
    path = sys.argv[1]
    url = parse_project_recursive(path)
    print(json.dumps({"image_url": url}))