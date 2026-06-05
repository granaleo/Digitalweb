import requests
from PIL import Image
from io import BytesIO
import os

# URLs de las imágenes
images = {
    'ligas.jpg': 'https://images.unsplash.com/photo-1579952363873-27f3bade9f55?w=800&q=80',
    'hosting.jpg': 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=800&q=80',
    'web.jpg': 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?w=800&q=80',
    'club.jpg': 'https://images.unsplash.com/photo-1579952363873-27f3bade9f55?w=800&q=80',
    'reservas.jpg': 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=800&q=80',
    'ecommerce.jpg': 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?w=800&q=80',
    'sistemas.jpg': 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=800&q=80',
    'dominios.jpg': 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?w=800&q=80'
}

# Asegurarse de que el directorio existe
if not os.path.exists('imagenes'):
    os.makedirs('imagenes')

# Descargar y optimizar cada imagen
for filename, url in images.items():
    print(f'Descargando {filename}...')
    response = requests.get(url)
    img = Image.open(BytesIO(response.content))
    
    # Redimensionar manteniendo la proporción
    width, height = img.size
    new_height = 400
    new_width = int(width * (new_height / height))
    img = img.resize((new_width, new_height), Image.Resampling.LANCZOS)
    
    # Guardar optimizado
    output_path = os.path.join('imagenes', filename)
    img.save(output_path, 'JPEG', quality=85, optimize=True)
    print(f'Guardado en {output_path}')

print('¡Proceso completado!') 