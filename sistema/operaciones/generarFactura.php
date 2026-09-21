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

    WHERE v.IdVenta = $noFactura

    ORDER BY dva.Cod_articulo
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


// CANTIDAD

$pdf->Cell(
    20,
    8,
    'CANT.',
    1,
    0,
    'C',
    true
);


// PRODUCTO

$pdf->Cell(
    85,
    8,
    'PRODUCTO',
    1,
    0,
    'C',
    true
);


// PRECIO

$pdf->Cell(
    27,
    8,
    'PRECIO',
    1,
    0,
    'C',
    true
);


// DESCUENTO

$pdf->Cell(
    28,
    8,
    'DESCUENTO',
    1,
    0,
    'C',
    true
);


// TOTAL

$pdf->Cell(
    30,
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


        // Cantidad

        $pdf->Cell(
            20,
            7,
            $fila['Cantidad'] . ' ' . $fila['unidad'],
            1,
            0,
            'C'
        );


        // Producto

        $nombreProducto =
            mb_convert_encoding(
                $fila['nombreArticulo'],
                'ISO-8859-1',
                'UTF-8'
            );

        $pdf->Cell(
            85,
            7,
            $nombreProducto,
            1,
            0,
            'L'
        );


        // Precio

        $pdf->Cell(
            27,
            7,
            'S/. ' . number_format(
                $precioVenta,
                2
            ),
            1,
            0,
            'R'
        );


        // Descuento

        $pdf->Cell(
            28,
            7,
            number_format(
                $descuento,
                2
            ) . '%',
            1,
            0,
            'C'
        );


        // Total

        $pdf->Cell(
            30,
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

$pdf->SetFont(
    'Arial',
    '',
    8.5
);


// Primera fila

$pdf->Cell(
    95,
    7,
    'Forma de pago: ' . $formaPago,
    1,
    0,
    'L'
);


// Subtotal

$pdf->SetFont(
    'Arial',
    'B',
    8.5
);

$pdf->Cell(
    65,
    7,
    'SUBTOTAL S/.',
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
        $subtotalGeneral,
        2
    ),
    1,
    1,
    'R'
);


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


// Descuento

$pdf->SetFont(
    'Arial',
    'B',
    8.5
);

$pdf->Cell(
    65,
    7,
    'DESCUENTO S/.',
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
        $descuentoGeneral,
        2
    ),
    1,
    1,
    'R'
);


// ============================================================
// TARJETA
// ============================================================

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
// VUELTO
// ============================================================

if ($vuelto > 0) {

    $pdf->SetTextColor(
        40,
        40,
        40
    );

    $pdf->SetFont(
        'Arial',
        '',
        8.5
    );

    $pdf->Cell(
        95,
        7,
        'Vuelto recibido: S/. ' .
        number_format(
            $vuelto,
            2
        ),
        1,
        0,
        'L'
    );


    $pdf->SetFont(
        'Arial',
        'B',
        8.5
    );

    $pdf->Cell(
        65,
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
        '',
        8.5
    );

    $pdf->Cell(
        95,
        7,
        'Saldo pendiente: S/. ' .
        number_format(
            $saldo,
            2
        ),
        1,
        0,
        'L'
    );


    $pdf->SetFont(
        'Arial',
        'B',
        8.5
    );

    $pdf->Cell(
        65,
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