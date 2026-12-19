# Optimizador Pro

Plugin de WordPress de Condimo: velocidad, SEO, GEO/AEO, analítica y seguridad.

El código del plugin está en la carpeta `optimizador-pro/`.

## Cómo publicar una versión nueva

Todos los WordPress que tienen el plugin (desde la 2.9.0) buscan versiones nuevas en las **Releases** de este repositorio.

**Desde la 2.9.1 cada versión tiene que ir firmada.** Los sitios revisan la firma antes de instalar y rechazan cualquier zip sin firma válida o con un archivo cambiado, de más o de menos. La clave privada está en la carpeta `firma-actualizaciones` de la computadora de Condimo y **nunca** se sube acá: así, aunque alguien tomara esta cuenta de GitHub, no podría mandar código a los sitios.

Para publicar:

1. Hacé los cambios en `optimizador-pro/`.
2. Subí el número de versión en **dos lugares** de `optimizador-pro/optimizador-pro.php`:
   - `Version:           2.9.2`
   - `define( 'OPRO_VERSION', '2.9.2' );`

   Subilo también en `optimizador-pro/readme.txt`: el `Stable tag:` y una entrada nueva `= 2.9.2 =` en el Changelog.
3. **Firmá la versión** (siempre al final, después del último cambio):

   ```
   php herramientas/firmar.php optimizador-pro "../firma-actualizaciones/clave-firma-optimizador-pro-NO-COMPARTIR.txt"
   ```

   Esto escribe `optimizador-pro/firma.json` y `optimizador-pro/firma.sig`. Si después tocás cualquier archivo, hay que volver a firmar.
4. Guardá y subí los cambios, y creá la etiqueta de la versión:

   ```
   git add -A
   git commit -m "Versión 2.9.2"
   git tag v2.9.2
   git push
   git push --tags
   ```

5. GitHub revisa la firma, arma solo el zip y publica la Release. Se ve en la pestaña **Actions** como "Publicar versión" y tarda un minuto. Si la firma no está o no coincide, no publica nada y lo marca en rojo.
6. En cada sitio aparece "Hay una nueva versión de Optimizador Pro" en **Plugins**. Tarda hasta 6 horas, o aparece al instante con **Escritorio → Actualizaciones → Comprobar de nuevo**. Se actualiza con el botón de siempre.

**Sin usar la terminal:** también se puede crear la Release a mano en GitHub.
1. Andá a **Releases → Draft a new release** y poné la etiqueta `v2.9.2`.
2. Adjuntá el zip `optimizador-pro-2.9.2.zip`, ya firmado. La carpeta de adentro se tiene que llamar `optimizador-pro`.

**Importante:**
- El repositorio tiene que seguir siendo **público**; si no, los sitios no pueden descargar las actualizaciones.
- Si se pierde la clave privada, las versiones nuevas no se pueden instalar desde el panel. Habría que subir a mano, en cada sitio, una versión con una clave nueva. Guardá una copia de la clave en otro lugar.
- Emergencia: si un sitio tiene que instalar una versión sin firma, se puede agregar `define( 'OPRO_SKIP_UPDATE_SIGNATURE', true );` en su `wp-config.php` y quitarlo después.
