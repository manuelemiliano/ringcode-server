import os
import sys
import json
from graphviz import Digraph

def extract_class_name(file_path):
    # Retorna el nombre de la clase basado en el nombre del archivo
    return os.path.basename(file_path).replace('.php', '')

def analyze_dependencies(project_path):
    dot = Digraph(comment='Arquitectura Framedev v12', format='png')
    dot.attr(rankdir='LR', size='10') # De izquierda a derecha

    relations = []
    
    # Buscamos en la carpeta Http/Controllers
    controllers_path = os.path.join(project_path, 'app/Http/Controllers')
    
    if os.path.exists(controllers_path):
        for root, _, files in os.walk(controllers_path):
            for file in files:
                if file.endswith('.php'):
                    ctrl_name = extract_class_name(file)
                    dot.node(ctrl_name, ctrl_name, shape='ellipse', color='blue')
                    
                    # Leemos el archivo para buscar qué Services usa
                    with open(os.path.join(root, file), 'r') as f:
                        content = f.read()
                        # Si el controlador usa un Service (basado en convención de nombres)
                        if 'Service' in content:
                            # Aquí es donde el paso 2 se pone proactivo:
                            # Detectamos el uso de servicios inyectados
                            # (Simplificado para este ejemplo inicial)
                            dot.node('DataService', 'DataService', shape='box', color='green')
                            dot.edge(ctrl_name, 'DataService', label='Inyecta')

    # Guardamos el diagrama en el storage de Laravel
    output_path = os.path.join(project_path, 'storage/app/public/architecture_map')
    dot.render(output_path, cleanup=True)
    return output_path + '.png'

if __name__ == "__main__":
    path = sys.argv[1]
    image_url = analyze_dependencies(path)
    print(json.dumps({"image_path": image_url}))