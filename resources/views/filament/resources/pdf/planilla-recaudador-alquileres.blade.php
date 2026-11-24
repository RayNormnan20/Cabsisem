<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Planilla Recaudador Alquileres - {{ $rutaNombre }}</title>
    <style>
    body {
        font-family: Arial, sans-serif;
        font-size: 12px;
    }

    .header {
        text-align: center;
        margin-bottom: 20px;
    }

    .title {
        font-size: 16px;
        font-weight: bold;
    }

    .subtitle {
        font-size: 14px;
        margin-bottom: 10px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th,
    td {
        border: 1px solid #ddd;
        padding: 5px;
        text-align: left;
    }

    th {
        background-color: #f2f2f2;
        font-weight: bold;
    }

    .text-right {
        text-align: right;
    }
    </style>
</head>

<body>
    <div class="header">
        <div class="title">Planilla Recaudador Alquileres</div>
        <div class="subtitle">Ruta: {{ $rutaNombre }}</div>
        <div>Fecha: {{ $fecha }}</div>
    </div>

    <div style="background-color: #f59e0b; color: white; padding: 8px; font-weight: bold; margin-bottom: 10px;">
        FORMALES
    </div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Edificio</th>
                <th>Dep.</th>
                <th>Cliente</th>
                <th>Dirección</th>
                <th>Inicio</th>
                <th>Alquiler</th>
                <th>Saldo</th>
                <th>Total Impuesto</th>
                <th>Impuesto Pagados</th>
                <th>Garantía cancelada</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @foreach($alquileresFormales as $index => $alquiler)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $alquiler->departamento?->edificio?->nombre ?? 'Sin edificio' }}</td>
                <td>{{ $alquiler->departamento?->numero_departamento ?? 'S/N' }}</td>
                <td>{{ $alquiler->inquilino?->nombre_completo ?? 'Sin cliente' }}</td>
                <td>{{ trim(implode(' - ', array_filter([$alquiler->inquilino?->direccion, $alquiler->inquilino?->direccion2]))) ?: '-' }}</td>
                <td>{{ $alquiler->fecha_inicio ? \Carbon\Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') : '-' }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_alquiler_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->saldo_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_total_impuesto_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_impuesto_pagado_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) (data_get($alquiler, 'suma_garantia') ?? 0), 2) }}</td>
                <td>{{ strtoupper((string) ($alquiler->estado_alquiler ?? '---')) }}</td>
            </tr>
            @endforeach
            <tr style="background-color: #f59e0b; color: white; font-weight: bold;">
                <td colspan="6">TOTALES</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesFormales['alquiler'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesFormales['saldo'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesFormales['total_impuesto'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesFormales['impuesto_pagado'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesFormales['garantia_cancelada'] ?? 0), 2) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div style="background-color: #10b981; color: white; padding: 8px; font-weight: bold; margin: 20px 0 10px 0;">
        NO FORMALES
    </div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Edificio</th>
                <th>Dep.</th>
                <th>Cliente</th>
                <th>Dirección</th>
                <th>Inicio</th>
                <th>Alquiler</th>
                <th>Saldo</th>
                <th>Total Impuesto</th>
                <th>Impuesto Pagados</th>
                <th>Garantía cancelada</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @foreach($alquileresNoFormales as $index => $alquiler)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $alquiler->departamento?->edificio?->nombre ?? 'Sin edificio' }}</td>
                <td>{{ $alquiler->departamento?->numero_departamento ?? 'S/N' }}</td>
                <td>{{ $alquiler->inquilino?->nombre_completo ?? 'Sin cliente' }}</td>
                <td>{{ trim(implode(' - ', array_filter([$alquiler->inquilino?->direccion, $alquiler->inquilino?->direccion2]))) ?: '-' }}</td>
                <td>{{ $alquiler->fecha_inicio ? \Carbon\Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') : '-' }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_alquiler_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->saldo_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_total_impuesto_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($alquiler->monto_impuesto_pagado_planilla ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) (data_get($alquiler, 'suma_garantia') ?? 0), 2) }}</td>
                <td>{{ strtoupper((string) ($alquiler->estado_alquiler ?? '---')) }}</td>
            </tr>
            @endforeach
            <tr style="background-color: #10b981; color: white; font-weight: bold;">
                <td colspan="6">TOTALES</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesNoFormales['alquiler'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesNoFormales['saldo'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesNoFormales['total_impuesto'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesNoFormales['impuesto_pagado'] ?? 0), 2) }}</td>
                <td class="text-right">S/ {{ number_format((float) ($totalesNoFormales['garantia_cancelada'] ?? 0), 2) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
</body>

</html>

