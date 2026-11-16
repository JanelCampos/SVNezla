<?php

require('../../conexion.php');
require('../plantillaFactura.php');

header('Content-Type: text/html; charset=UTF-8');


// ============================================================
// NÚMERO DE VENTA
// ============================================================

$noFactura = isset($_REQUEST['f'])
    ? (int)$_REQUEST['f']
    : 0;


// ============================================================
// CREAR PDF
// ============================================================

$pdf = new facturaPDF();

$pdf->AddPage();


// ============================================================
// OBTENER INFORMACIÓN DE LA VENTA
// ============================================================

$query_venta = $conexionDB->prepare("
    SELECT
        saldo,
        vuelto,
        efectivo,
        tarjeta,
        Total,
        Medio_Pago

    FROM ventas

    WHERE IdVenta = ?
");

$query_venta->bind_param(
    "i",
    $noFactura
);

$query_venta->execute();

$resultVenta = $query_venta->get_result();

$dataVenta = $resultVenta->fetch_assoc();


// ============================================================
// VALORES DE LA VENTA
// ============================================================

$saldo = isset($dataVenta['saldo'])
    ? (float)$dataVenta['saldo']
    : 0;

$vuelto = isset($dataVenta['vuelto'])
    ? (float)$dataVenta['vuelto']
    : 0;

$efectivo = isset($dataVenta['efectivo'])
    ? (float)$dataVenta['efectivo']
    : 0;

$tarjeta = isset($dataVenta['tarjeta'])
    ? (float)$dataVenta['tarjeta']
    : 0;

$totalVenta = isset($dataVenta['Total'])
    ? (float)$dataVenta['Total']
    : 0;

$medioPago = isset($dataVenta['Medio_Pago'])
    ? $dataVenta['Medio_Pago']
    : '';

$importe = $efectivo + $tarjeta;

// ============================================================
// DETERMINAR FORMA DE PAGO
// ============================================================

if ($efectivo > 0 && $tarjeta > 0) {

    $formaPago = 'EFECTIVO + TARJETA';

} elseif ($efectivo > 0) {

    $formaPago = 'EFECTIVO';

} elseif ($tarjeta > 0) {

    $formaPago = 'TARJETA';

} else {

    $formaPago = $medioPago;
}


// ============================================================
// OBTENER PRODUCTOS
// ============================================================

$sqlp = "
    SELECT

        dva.Cod_articulo,

        COALESCE(a.codigoBarras, '') AS codigoBarras,
        COALESCE(a.Marca, '') AS marca,

        dva.nombreArticulo,

        dva.Cantidad,

        dva.precio_venta,

        dva.PorcentajeDescuento AS Descuento,

        dva.PrecioConDescuento AS precioConDescuento,

        dva.Total AS subTotal,

        dva.unidad

    FROM ventas v

    INNER JOIN detalle_venta_articulos dva
        ON dva.Cod_Venta = v.IdVenta

    LEFT JOIN articulos a
        ON a.IdArticulo = dva.Cod_articulo

    WHERE v.IdVenta = $noFactura

    ORDER BY dva.IdDetalle_Venta_Articulo ASC
";

$queryprod = $conexionDB->query($sqlp);


// ============================================================
// TABLA DE PRODUCTOS
// ============================================================

$pdf->SetFont(
    'Arial',
    'B',
    9
);


// ============================================================
// CABECERA AZUL
// ============================================================

$pdf->SetFillColor(
    31,
    92,
    132
);

$pdf->SetTextColor(
    255,
    255,
    255
);

// 1. ITEM
$pdf->Cell(
    10,
    8,
    'ITEM',
    1,
    0,
    'C',
    true
);

// 2. CÓDIGO
$pdf->Cell(
    28,
    8,
    mb_convert_encoding('CÓDIGO', 'ISO-8859-1', 'UTF-8'),
    1,
    0,
    'C',
    true
);

// 3. DESCRIPCIÓN
$pdf->Cell(
    65,
    8,
    mb_convert_encoding('DESCRIPCIÓN', 'ISO-8859-1', 'UTF-8'),
    1,
    0,
    'C',
    true
);

// 3.1 Marca
$pdf->Cell(
    20,
    8,
    mb_convert_encoding('MARCA', 'ISO-8859-1', 'UTF-8'),
    1,
    0,
    'C',
    true
);

// 4. CANTIDAD
$pdf->Cell(
    20,
    8,
    'CANT.',
    1,
    0,
    'C',
    true
);

// 5. PRECIO
$pdf->Cell(
    22,
    8,
    'PRECIO',
    1,
    0,
    'C',
    true
);

// 6. TOTAL
$pdf->Cell(
    25,
    8,
    'TOTAL',
    1,
    1,
    'C',
    true
);


// ============================================================
// FILAS
// ============================================================

$pdf->SetFont(
    'Arial',
    '',
    8.5
);

$pdf->SetTextColor(
    40,
    40,
    40
);

$pdf->SetFillColor(
    255,
    255,
    255
);


$subtotalGeneral = 0;

$descuentoGeneral = 0;
$i = 1;

if ($queryprod && $queryprod->num_rows > 0) {

    while ($fila = $queryprod->fetch_assoc()) {

        $cantidad = (float)$fila['Cantidad'];

        $precioOriginal = (float)$fila['precio_venta'];

        $descuento = (float)$fila['Descuento'];

        $precioVenta = $precioOriginal;

        // ====================================================
        // PRECIO CON DESCUENTO
        // ====================================================

        if ($descuento > 0) {

            $precioVenta =
                (float)$fila['precioConDescuento'];
        }


        // ====================================================
        // SUBTOTAL DEL PRODUCTO
        // ====================================================

        $subTotal = $cantidad * $precioVenta;


        // ====================================================
        // DESCUENTO MONETARIO
        // ====================================================

        $subtotalSinDescuento =
            $cantidad * $precioOriginal;

        $descuentoMonto =
            $subtotalSinDescuento - $subTotal;


        $subtotalGeneral += $subTotal;

        $descuentoGeneral += $descuentoMonto;


        // ====================================================
        // FILA
        // ====================================================

        $yActual = $pdf->GetY();

        // 1. ITEM
        $pdf->Cell(
            10,
            7,
            $i,
            1,
            0,
            'C'
        );

        $i = $i + 1;

        // 2. CÓDIGO
        $codigoArticulo = !empty($fila['codigoBarras']) ? $fila['codigoBarras'] : '-';
        $pdf->Cell(
            28,
            7,
            mb_convert_encoding($codigoArticulo, 'ISO-8859-1', 'UTF-8'),
            1,
            0,
            'C'
        );

        // 3. DESCRIPCIÓN
        $nombreProducto =
            mb_convert_encoding(
                $fila['nombreArticulo'],
                'ISO-8859-1',
                'UTF-8'
            );

        $pdf->Cell(
            65,
            7,
            $nombreProducto,
            1,
            0,
            'L'
        );

        // 3.1 MARCA
        $marca =
            mb_convert_encoding(
                $fila['marca'],
                'ISO-8859-1',
                'UTF-8'
            );

        $pdf->Cell(
            20,
            7,
            $marca,
            1,
            0,
            'L'
        );

        // 4. CANTIDAD
        $unidadTxt = !empty($fila['unidad']) ? ' ' . $fila['unidad'] : '';
        $pdf->Cell(
            20,
            7,
            $fila['Cantidad'] . $unidadTxt,
            1,
            0,
            'C'
        );

        // 5. PRECIO
        $pdf->Cell(
            22,
            7,
            'S/. ' . number_format(
                $precioVenta,
                2
            ),
            1,
            0,
            'R'
        );

        // 6. TOTAL
        $pdf->Cell(
            25,
            7,
            'S/. ' . number_format(
                $subTotal,
                2
            ),
            1,
            1,
            'R'
        );

    }
}


// ============================================================
// SI NO HAY PRODUCTOS
// ============================================================

else {

    $pdf->Cell(
        190,
        10,
        'No hay productos registrados para esta venta.',
        1,
        1,
        'C'
    );
}


// ============================================================
// ESPACIO
// ============================================================

$pdf->Ln(7);


// ============================================================
// SECCIÓN FORMA DE PAGO + TOTALES
// ============================================================


// ------------------------------------------------------------
// ENCABEZADOS
// ------------------------------------------------------------

$pdf->SetFont(
    'Arial',
    'B',
    9
);

$pdf->SetFillColor(
    235,
    238,
    240
);

$pdf->SetTextColor(
    50,
    50,
    50
);


// FORMA DE PAGO

$pdf->Cell(
    95,
    7,
    'FORMA DE PAGO',
    1,
    0,
    'L',
    true
);


// TOTALES

$pdf->Cell(
    95,
    7,
    'TOTALES',
    1,
    1,
    'C',
    true
);


// ============================================================
// FORMA DE PAGO
// ============================================================

// EFECTIVO
// ============================================================

$pdf->SetFont(
    'Arial',
    '',
    8.5
);

$pdf->Cell(
    95,
    7,
    'Efectivo: S/. ' .
    number_format(
        $efectivo,
        2
    ),
    1,
    0,
    'L'
);

// TOTAL

$pdf->SetFont(
    'Arial',
    'B',
    10
);

$pdf->SetTextColor(
    31,
    92,
    132
);

$pdf->Cell(
    65,
    7,
    'TOTAL A PAGAR S/.',
    1,
    0,
    'R'
);

$pdf->Cell(
    30,
    7,
    number_format(
        $totalVenta,
        2
    ),
    1,
    1,
    'R'
);

// ============================================================
// TARJETA
// ============================================================

$pdf->SetFont(
    'Arial',
    '',
    8.5
);

$pdf->SetTextColor(
    50,
    50,
    50
);

$pdf->Cell(
    95,
    7,
    'Tarjeta: S/. ' .
    number_format(
        $tarjeta,
        2
    ),
    1,
    0,
    'L'
);

//importe
$pdf->SetFont(
        'Arial',
        'B',
        8.5
    );

    $pdf->SetTextColor(
        31,
        92,
        132
    );

    $pdf->Cell(
        65,
        7,
        'IMPORTE S/.',
        1,
        0,
        'R'
    );

    $pdf->SetFont(
        'Arial',
        '',
        8.5
    );

    $pdf->Cell(
        30,
        7,
        number_format(
            $importe,
            2
        ),
        1,
        1,
        'R'
    );

//Vuelto
if($vuelto > 0){
    $pdf->SetFont(
        'Arial',
        'B',
        8.5
    );

    $pdf->Cell(
        160,
        7,
        'VUELTO S/.',
        1,
        0,
        'R'
    );

    $pdf->SetFont(
        'Arial',
        '',
        8.5
    );

    $pdf->Cell(
        30,
        7,
        number_format(
            $vuelto,
            2
        ),
        1,
        1,
        'R'
    );
}


// ============================================================
// SALDO
// ============================================================

if ($saldo > 0) {

    $pdf->SetFont(
        'Arial',
        'B',
        8.5
    );

    $pdf->Cell(
        160,
        7,
        'SALDO S/.',
        1,
        0,
        'R'
    );

    $pdf->SetFont(
        'Arial',
        '',
        8.5
    );

    $pdf->Cell(
        30,
        7,
        number_format(
            $saldo,
            2
        ),
        1,
        1,
        'R'
    );
}

// ============================================================
// FIRMAS
// ============================================================

$pdf->Ln(22);


// Líneas para firmas

$pdf->SetDrawColor(
    100,
    100,
    100
);

$pdf->Line(
    25,
    $pdf->GetY(),
    85,
    $pdf->GetY()
);

$pdf->Line(
    125,
    $pdf->GetY(),
    185,
    $pdf->GetY()
);


$pdf->Ln(2);


// Títulos

$pdf->SetFont(
    'Arial',
    'B',
    8.5
);

$pdf->SetTextColor(
    50,
    50,
    50
);

$pdf->Cell(
    95,
    6,
    'Entregado Conforme',
    0,
    0,
    'C'
);

$pdf->Cell(
    95,
    6,
    'Recibido Conforme',
    0,
    1,
    'C'
);


// Nombres

$pdf->SetFont(
    'Arial',
    '',
    8
);

$pdf->Cell(
    95,
    5,
    '(Nezla Autopartes)',
    0,
    0,
    'C'
);

$pdf->Cell(
    95,
    5,
    '(Cliente)',
    0,
    1,
    'C'
);


// ============================================================
// GENERAR PDF
// ============================================================

$pdf->Output(
    '',
    'Ticket de venta Nro ' . $noFactura . '.pdf'
);

?>