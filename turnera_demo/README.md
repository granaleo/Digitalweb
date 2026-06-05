# Sistema de Turnera - Digitalweb

Sistema de gestión de colas para supermercado con 12 cajas y 1 terminal servidora.

## Estructura del Sistema

### Componentes:
1. **Terminal Servidora** (`servidora.php`): Pantalla de muestra que muestra qué caja está disponible
2. **Gestión de Cajas** (`cajas.php`): Interfaz para las 12 cajas donde se puede llamar clientes
3. **API** (`api.php`): Sistema de comunicación entre cajas y servidora
4. **Página Principal** (`index.php`): Selector de modo (Servidora o Cajas)

## Funcionalidad

- Cada una de las 12 cajas puede llamar clientes haciendo clic en "Llamar Cliente"
- Cuando una caja llama, la terminal servidora muestra "PASE POR LA CAJA Nº XX" en letra grande
- El mensaje se muestra durante 10 segundos y luego se resetea automáticamente
- La terminal servidora actualiza cada segundo para mostrar el estado actual

## Uso

1. Acceder a `turnera/index.php`
2. Seleccionar:
   - **Terminal Servidora**: Para mostrar la pantalla a los clientes
   - **Cajas de Supermercado**: Para gestionar las 12 cajas

## Archivos

- `index.php` - Página principal de selección
- `servidora.php` - Terminal servidora (pantalla de muestra)
- `cajas.php` - Interfaz de gestión de cajas
- `api.php` - API REST para comunicación
- `data/estado.json` - Archivo de estado (se crea automáticamente)

## Notas Técnicas

- Usa archivos JSON para la comunicación (no requiere base de datos)
- Actualización en tiempo real mediante polling AJAX
- Diseño responsive y moderno
- Auto-reseteo después de 10 segundos

