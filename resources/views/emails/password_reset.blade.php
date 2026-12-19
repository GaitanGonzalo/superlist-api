<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar contraseña - SUPERLISTAPP</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background-color: #f4f6f8; margin: 0; padding: 24px;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
        <tr>
            <td style="background-color: #008080; color: #ffffff; padding: 24px; text-align: center;">
                <h1 style="margin: 0; font-size: 22px; letter-spacing: 0.5px;">SUPERLISTAPP</h1>
            </td>
        </tr>
        <tr>
            <td style="padding: 32px 24px; color: #1f2937;">
                <p style="margin-top: 0; font-size: 16px;">Hola <strong>{{ $userName }}</strong>,</p>
                <p style="font-size: 15px; line-height: 1.6;">
                    Recibimos una solicitud para restablecer la contraseña de tu cuenta. Haz clic en el botón de abajo para elegir una nueva contraseña:
                </p>
                <p style="text-align: center; margin: 28px 0;">
                    <a href="{{ $resetUrl }}"
                       style="display: inline-block; background-color: #008080; color: #ffffff; text-decoration: none; padding: 14px 28px; border-radius: 8px; font-weight: bold; font-size: 15px;">
                        Restablecer contraseña
                    </a>
                </p>
                <p style="font-size: 13px; color: #4b5563; line-height: 1.5;">
                    Este enlace expirará en <strong>{{ $expiresInMinutes }} minutos</strong> y solo puede utilizarse una vez.
                </p>
                <p style="font-size: 13px; color: #4b5563; line-height: 1.5;">
                    Si el botón no funciona, copia y pega el siguiente enlace en tu navegador:
                </p>
                <p style="font-size: 12px; word-break: break-all; color: #0f766e;">
                    <a href="{{ $resetUrl }}" style="color: #0f766e;">{{ $resetUrl }}</a>
                </p>
                <hr style="border: none; border-top: 1px solid #e5e7eb; margin: 24px 0;">
                <p style="font-size: 12px; color: #6b7280; margin-bottom: 0;">
                    Si no solicitaste cambiar tu contraseña, puedes ignorar este correo de forma segura.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
