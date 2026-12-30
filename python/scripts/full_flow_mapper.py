import os
import re
import sys
import json
from graphviz import Digraph

def find_controller_file(project_path, controller_name):
    search_path = os.path.join(project_path, 'app/Http/Controllers')
    if not os.path.exists(search_path): return None
    for root, _, files in os.walk(search_path):
        if f"{controller_name}.php" in files:
            return os.path.join(root, f"{controller_name}.php")
    return None

def analyze_model_relations(project_path, model_name, dot, processed_models):
    if model_name in processed_models: return
    processed_models.add(model_name)
    model_path = os.path.join(project_path, 'app/Models', f"{model_name}.php")
    if not os.path.exists(model_path): return

    with open(model_path, 'r', encoding='utf-8') as f:
        content = f.read()

    # Regex para capturar relaciones (hasMany, belongsTo, etc.)
    rel_pattern = r"return\s+\$this->(hasMany|belongsTo|hasOne|belongsToMany)\s*\(\s*(?:['\"]?([a-zA-Z0-9\\]+)['\"]?|([a-zA-Z0-9]+)::class)"
    relations = re.findall(rel_pattern, content)

    for rel_type, rel_name_str, rel_name_class in relations:
        related_model = (rel_name_str or rel_name_class).split('\\')[-1]
        dot.node(related_model, f"Modelo:\n{related_model}", shape='database', fillcolor='#f3f0ff', color='#7c3aed')
        dot.edge(model_name, related_model, label=rel_type, style='dotted', color='#a855f7', arrowhead='none', fontsize='8')

def parse_full_flow(project_path):
    dot = Digraph(comment='Framedev Architect v12', format='svg')
    dot.attr(rankdir='LR', nodesep='0.5', ranksep='1.2', fontname='Verdana', bgcolor='#ffffff')
    dot.attr('node', style='filled, rounded', fontname='Verdana', fontsize='10', penwidth='2')

    routes_file = os.path.join(project_path, 'routes/framework.php')
    if not os.path.exists(routes_file): return {"error": "No framework.php"}

    with open(routes_file, 'r', encoding='utf-8') as f:
        content = f.read()

    pattern = r"Route::(get|post|put|delete)\('([^']+)',\s*\[([a-zA-Z0-9\\]+)::class,\s*'([a-zA-Z0-9]+)'\]\)"
    matches = re.findall(pattern, content)
    processed_models = set()

    for http_method, route, controller_raw, class_method in matches:
        controller_name = controller_raw.split('\\')[-1]
        route_id = f"route_{route}"
        dot.node(route_id, f"{http_method.upper()}: {route}", shape='cds', fillcolor='#fff7ed', color='#ea580c')

        file_path = find_controller_file(project_path, controller_name)
        if file_path:
            dot.node(controller_name, f"Controlador:\n{controller_name}@{class_method}", shape='ellipse', fillcolor='#eff6ff', color='#2563eb')
            dot.edge(route_id, controller_name)

            with open(file_path, 'r', encoding='utf-8') as cp:
                c_content = cp.read()
                for view_name in re.findall(r"(?:view|View::make)\s*\(\s*['\"]([^'\"]+)['\"]", c_content):
                    dot.node(f"v_{view_name}", f"Vista:\n{view_name}", shape='note', fillcolor='#f1f5f9', color='#475569')
                    dot.edge(controller_name, f"v_{view_name}", style='dashed')
                for model in re.findall(r"use App\\Models\\([a-zA-Z0-9]+);", c_content):
                    dot.node(model, f"Modelo:\n{model}", shape='database', fillcolor='#f3f0ff', color='#7c3aed')
                    dot.edge(controller_name, model, label='usa')
                    analyze_model_relations(project_path, model, dot, processed_models)

    output_base = os.path.join(project_path, 'storage/app/public/full_flow_map')
    try:
        # Genera el archivo localmente en storage/app/public/full_flow_map.svg
        dot.render(output_base, format='svg', cleanup=True)
        return {"status": "success", "path": "storage/app/public/full_flow_map.svg"}
    except Exception as e:
        return {"status": "error", "message": str(e)}

if __name__ == "__main__":
    print(json.dumps(parse_full_flow(sys.argv[1])))