# Configuración del correo de recuperación

El envío de enlaces de recuperación usa SMTP autenticado mediante PHPMailer. La función aplica a cualquier cuenta de `usuarios`, independientemente de su rol.

1. Desde la carpeta del proyecto, ejecute `composer install`.
2. Copie `config/correo.local.example.php` como `config/correo.local.php`.
3. Configure host, puerto, cifrado, usuario y contraseña SMTP. Para Gmail, active la verificación en dos pasos y use una contraseña de aplicación, no la contraseña normal. Si `from_email` queda vacío, se usará automáticamente el usuario SMTP.
4. Configure `base_url` con la dirección pública de la aplicación, incluida la carpeta del proyecto. Para esta copia en XAMPP, la URL es `http://localhost/Crud-Abogados-branchMalagon/Crud-Abogados-malagon`; para usuarios externos debe ser un dominio accesible por Internet y usar HTTPS.
5. Reinicie Apache después de cambiar la configuración.

`config/correo.local.php` y `vendor/` están excluidos de Git. No agregue credenciales SMTP al repositorio. Si el envío falla, revise el log de errores de PHP/Apache. En entorno `local`, la pantalla también ofrece un enlace temporal de prueba; no se muestra en otros entornos.

Para comprobar cada paso desde la carpeta del proyecto, ejecute `C:\xampp\php\php.exe scripts\probar_correo.php`. Para enviar un correo de prueba real, use `C:\xampp\php\php.exe scripts\probar_correo.php linuxsr6@gmail.com --enviar`. El resultado confirma si el servidor SMTP acepta el mensaje; también revise Spam/Correo no deseado.
