import os
import re
import sys
import json
from graphviz import Digraph

def parse_routes(project_path):
    routes_file = os.path.join(project_path, 'routes/web.php')
    if not os.path.exists(routes_file):
        return {"error": "No se encontró web.php"}

    dot = Digraph(comment='Mapa de Rutas Framedev', format='png')
    dot.attr(rankdir='LR')

    with open(routes_file, 'r') as f:
        content = f.read()

    # Buscamos patrones tipo: Route::get('/ruta', [Controlador::class, 'metodo'])
    # Este regex es una simplificación proactiva
    pattern = r"Route::[a-z]+\('([^']+)',\s*\[([a-zA-Z0-9]+)::class,\s*'([a-zA-Z0-9]+)'\]\)"
    matches = re.findall(pattern, content)

    for route, controller, method in matches:
        # Creamos los nodos en el diagrama
        dot.node(route, f"Ruta: {route}", shape='cds', color='orange')
        dot.node(controller, f"{controller}\n({method})", shape='ellipse', color='blue')
        
        # Conectamos la ruta con el controlador
        dot.edge(route, controller, label='Llama a')

        # Proactividad: Intentamos buscar si el controlador usa un Modelo
        controller_path = os.path.join(project_path, f'app/Http/Controllers/{controller}.php')
        if os.path.exists(controller_path):
            with open(controller_path, 'r') as cp:
                c_content = cp.read()
                # Buscamos si importa algún modelo en la carpeta Models
                models = re.findall(r"use App\\Models\\([a-zA-Z0-9]+);", c_content)
                for model in models:
                    dot.node(model, f"Modelo: {model}", shape='database', color='green')
                    dot.edge(controller, model, label='Consulta')

    output_path = os.path.join(project_path, 'storage/app/public/route_map')
    dot.render(output_path, cleanup=True)
    return output_path + '.png'

if __name__ == "__main__":
    path = sys.argv[1]
    img = parse_routes(path)
    print(json.dumps({"image_url": "/storage/route_map.png"}))