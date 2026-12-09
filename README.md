# Optimizador Pro

Plugin de WordPress de Condimo: velocidad, SEO, GEO/AEO, analítica y seguridad.

El código del plugin está en la carpeta `optimizador-pro/`.

## Cómo publicar una versión nueva

Todos los WordPress que tienen el plugin (desde la 2.9.0) buscan versiones nuevas en las **Releases** de este repositorio. Para publicar:

1. Hacé los cambios en `optimizador-pro/`.
2. Subí el número de versión en **dos lugares** de `optimizador-pro/optimizador-pro.php`:
   - `Version:           2.9.1`
   - `define( 'OPRO_VERSION', '2.9.1' );`
   y en `optimizador-pro/readme.txt` (`Stable tag:` y una entrada nueva `= 2.9.1 =` en el Changelog).
3. Guardá y subí los cambios, y creá la etiqueta de la versión:

   ```
   git add -A
   git commit -m "Versión 2.9.1"
   git tag v2.9.1
   git push
   git push --tags
   ```

4. GitHub arma solo el zip y publica la Release (pestaña **Actions** → "Publicar versión"; tarda un minuto).
5. En cada sitio aparece "Hay una nueva versión de Optimizador Pro" en **Plugins** (en hasta 6 horas, o al instante con **Escritorio → Actualizaciones → Comprobar de nuevo**). Se actualiza con el botón de siempre.

Sin usar la terminal: también se puede crear la Release a mano en GitHub (**Releases → Draft a new release**, etiqueta `v2.9.1`, adjuntar el zip `optimizador-pro-2.9.1.zip` cuya carpeta de adentro se llame `optimizador-pro`).

**Importante:** el repositorio tiene que seguir siendo **público**, si no los sitios no pueden descargar las actualizaciones.
