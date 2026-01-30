import os
import re
import sys
import json
from graphviz import Digraph

def parse_enhanced_routes(project_path):
    routes_file = os.path.join(project_path, 'routes/web.php')
    dot = Digraph(comment='Mapa de Seguridad Framedev', format='png')
    dot.attr(rankdir='LR', nodesep='0.5')

    with open(routes_file, 'r') as f:
        content = f.read()

    # Regex mejorado para capturar: Método, Ruta, Controlador, Método de clase y Middleware
    # Busca patrones como: Route::post('/url', [Ctrl::class, 'metodo'])->middleware('auth')
    pattern = r"Route::(get|post|put|delete)\('([^']+)',\s*\[([a-zA-Z0-9]+)::class,\s*'([a-zA-Z0-9]+)'\]\)(?:->middleware\('([^']+)'\))?"
    matches = re.findall(pattern, content)

    for http_method, route, controller, class_method, middleware in matches:
        # Definir color según el método HTTP
        color = 'green' if http_method == 'get' else 'orange' if http_method == 'post' else 'red'
        
        # Crear etiqueta con información de seguridad
        permiso = f"\n[Protección: {middleware}]" if middleware else "\n[Público]"
        node_label = f"{http_method.upper()} {route}{permiso}"
        
        # Nodo de la Ruta (con forma de etiqueta de seguridad)
        dot.node(route, node_label, shape='rect', style='filled', fillcolor='white', color=color)
        
        # Nodo del Controlador
        dot.node(controller, f"{controller}\n@{class_method}", shape='ellipse', color='blue')
        
        # Conexión
        dot.edge(route, controller)

    output_path = os.path.join(project_path, 'storage/app/public/security_map')
    dot.render(output_path, cleanup=True)
    return "/storage/security_map.png"

if __name__ == "__main__":
    path = sys.argv[1]
    url = parse_enhanced_routes(path)
    print(json.dumps({"image_url": url}))