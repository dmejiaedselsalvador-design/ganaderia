@php
    $porKilo = $venta->modalidad_pago === 'por_kilo';
    $grupos = $venta->detalles->groupBy(fn ($d) => $d->categoria_snapshot ?: 'Sin categoría');
    $orden = ['Becerro', 'Torete', 'Toro', 'Becerra', 'Vaquilla', 'Vaca'];
    $grupos = $grupos->sortBy(fn ($g, $cat) => ($i = array_search($cat, $orden)) === false ? 99 : $i);
    $plural = fn ($c) => str_ends_with($c, 's') ? $c : $c . 's';
    $kgTotal = (float) $venta->detalles->sum('peso_venta');
    $abonos = $venta->abonos->where('estado', 'vigente');
    $pagado = $venta->totalPagado();
    $saldo = (float) $venta->saldo_pendiente;
    $meta = ['Folio' => $venta->folio_venta, 'Fecha' => $venta->fecha_venta?->format('d/m/Y'), 'Emisión' => now()->format('d/m/Y')];
@endphp
@extends('pdf.layout', ['titulo' => 'Liquidación de venta', 'meta' => $meta])

@section('contenido')
    <table class="ficha">
        <tr>
            <td>
                <span class="etiqueta">Comprador</span>
                <span class="valor">{{ $venta->cliente_nombre ?: ($venta->cliente->nombre ?? 'N/D') }}</span>
                @if ($venta->cliente_identificacion)<br><span class="nota">RFC {{ $venta->cliente_identificacion }}</span>@endif
            </td>
            <td>
                <span class="etiqueta">Contacto</span>
                <span class="valor">Tel. {{ $venta->cliente_telefono ?: 'sin teléfono' }}</span>
                <br><span class="nota">Destino: {{ $venta->destino ?: 'Entrega en corral' }}</span>
            </td>
            <td>
                <span class="etiqueta">Fecha de venta</span>
                <span class="valor">{{ $venta->fecha_venta?->format('d/m/Y') ?? 'N/D' }}</span>
                <br><span class="nota">{{ $porKilo ? 'Por kilo en báscula' : 'Precio por cabeza' }} · {{ $venta->condicion_pago === 'credito' ? 'Crédito' : 'Contado' }}</span>
            </td>
            <td>
                <span class="etiqueta">Ganado</span>
                <span class="valor">{{ $venta->detalles->count() }} cabezas</span>
                <br><span class="nota">{{ number_format($kgTotal, 1) }} kg de venta</span>
            </td>
        </tr>
    </table>

    @foreach ($grupos as $cat => $detalles)
        @php
            $kg = (float) $detalles->sum('peso_venta');
            $importe = (float) $detalles->sum('subtotal');
            $n = $detalles->count();
        @endphp
        <h2>{{ $plural($cat) }} ({{ $n }})</h2>
        <table class="datos">
            <thead>
                <tr><th style="width: 34%;">Arete</th><th class="r">Peso de venta</th><th class="r">{{ $porKilo ? 'Precio por kg' : 'Precio por cabeza' }}</th><th class="r">Importe</th></tr>
            </thead>
            <tbody>
                @foreach ($detalles as $d)
                    <tr>
                        <td class="mono">{{ $d->arete_snapshot }}</td>
                        <td class="r">{{ number_format((float) $d->peso_venta, 1) }} kg</td>
                        <td class="r">${{ number_format((float) $d->precio_unitario, 2) }}</td>
                        <td class="r">${{ number_format((float) $d->subtotal, 2) }}</td>
                    </tr>
                @endforeach
                <tr class="promedio">
                    <td>Promedio</td>
                    <td class="r">{{ number_format($kg / $n, 1) }} kg</td>
                    <td class="r">${{ number_format($porKilo ? ($kg > 0 ? $importe / $kg : 0) : $importe / $n, 2) }}</td>
                    <td></td>
                </tr>
                <tr class="total">
                    <td>Total {{ mb_strtolower($plural($cat)) }}</td>
                    <td class="r">{{ number_format($kg, 1) }} kg</td>
                    <td></td>
                    <td class="r">${{ number_format($importe, 2) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <h2>Pagos recibidos</h2>
    <table class="datos">
        <thead><tr><th>Concepto</th><th class="r" style="width: 25%;">Monto</th></tr></thead>
        <tbody>
            @forelse ($abonos as $ab)
                <tr><td>{{ $ab->fecha?->format('d/m/Y') }} · {{ ucfirst($ab->forma_pago) }}{{ $ab->referencia ? ' · ' . $ab->referencia : '' }}</td><td class="r">${{ number_format((float) $ab->monto, 2) }}</td></tr>
            @empty
                <tr><td colspan="2" class="gris">{{ $pagado > 0 ? 'Pagado de contado.' : 'Sin pagos registrados.' }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="resumen">
        <tr>
            <td style="width: 55%; padding-right: 14px;">
                <table class="cuenta">
                    <tr><td>Valor del ganado vendido</td><td class="r">${{ number_format((float) $venta->subtotal, 2) }}</td></tr>
                    @if ((float) $venta->descuento > 0)
                        <tr><td>Menos descuento / ajuste</td><td class="r rojo">−${{ number_format((float) $venta->descuento, 2) }}</td></tr>
                    @endif
                    <tr><td>Total de la venta</td><td class="r">${{ number_format((float) $venta->total_venta, 2) }}</td></tr>
                    <tr><td>Menos pagos recibidos</td><td class="r azul">−${{ number_format($pagado, 2) }}</td></tr>
                    <tr class="resultado"><td>Saldo</td><td class="r">${{ number_format($saldo, 2) }}</td></tr>
                </table>
                @if ($venta->condicion_pago === 'credito' && $venta->fecha_vencimiento && $saldo > 0)
                    <p class="nota" style="margin-top: 6px;">Fecha límite de pago: {{ $venta->fecha_vencimiento->format('d/m/Y') }}.</p>
                @endif
                @if ($venta->notas)<p class="nota" style="margin-top: 6px;">{{ $venta->notas }}</p>@endif
            </td>
            <td style="width: 45%;">
                <div class="destacado {{ $saldo > 0 ? 'rojo-caja' : '' }}">
                    <div class="rotulo">{{ $saldo > 0 ? 'Saldo pendiente del comprador' : 'Total cobrado al comprador' }}</div>
                    <div class="monto">${{ number_format($saldo > 0 ? $saldo : (float) $venta->total_venta, 2) }}</div>
                    <div class="nota">{{ $venta->estado === 'anulada' ? 'Venta anulada' : ($saldo > 0 ? 'Pendiente de cobro' : 'Venta liquidada') }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <div class="linea"></div>
                <div class="firma-nombre">{{ $venta->cliente_nombre ?: 'Comprador' }}</div>
                <div class="firma-rol">Recibí conforme · Comprador</div>
            </td>
            <td class="espacio"></td>
            <td>
                <div class="linea"></div>
                <div class="firma-nombre">{{ $venta->usuario->name ?? auth()->user()?->name ?? 'Control ganadero' }}</div>
                <div class="firma-rol">Entregué y autoricé · {{ \App\Support\Plantas::info('ganaderia')['marca'] ?? config('plantas.grupo') }}</div>
            </td>
        </tr>
    </table>
@endsection
