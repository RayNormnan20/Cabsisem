<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Comprobante de pago</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { margin: 0; color: #0f172a; }
        .cabecera { background-color: #0f172a; color: #ffffff; text-align: center; padding: 22px 0; }
        .cabecera h1 { margin: 0; font-size: 20px; letter-spacing: 1px; }
        .contenido { padding: 26px 30px; }
        table { width: 100%; border-collapse: collapse; }
        .etiqueta { color: #64748b; font-size: 12px; font-weight: bold; padding: 9px 0; }
        .valor { color: #0f172a; font-size: 16px; text-align: right; padding: 9px 0; }
        .monto { color: #16a34a; font-size: 26px; font-weight: bold; text-align: right; padding: 7px 0; }
        .pie { margin-top: 34px; color: #94a3b8; font-size: 10px; text-align: center; }
    </style>
</head>
<body>
    <div class="cabecera">
        <h1>COMPROBANTE DE PAGO</h1>
    </div>
    <div class="contenido">
        <table>
            <tr>
                <td class="etiqueta">CLIENTE</td>
                <td class="valor">{{ $cliente }}</td>
            </tr>
            <tr>
                <td class="etiqueta">FECHA</td>
                <td class="valor">{{ $fecha->format('d/m/Y') }}</td>
            </tr>
            <tr>
                <td class="etiqueta">HORA</td>
                <td class="valor">{{ $fecha->format('H:i') }}</td>
            </tr>
            <tr>
                <td class="etiqueta">MONTO</td>
                <td class="monto">S/ {{ number_format($monto, 2) }}</td>
            </tr>
            @if (! empty($cobrador))
                <tr>
                    <td class="etiqueta">COBRADOR</td>
                    <td class="valor">{{ $cobrador }}</td>
                </tr>
            @endif
            @if (! empty($referencia))
                <tr>
                    <td class="etiqueta">REFERENCIA</td>
                    <td class="valor">{{ $referencia }}</td>
                </tr>
            @endif
        </table>
        <div class="pie">Comprobante generado desde el panel web</div>
    </div>
</body>
</html>
