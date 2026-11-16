<?php 
    session_start();
    include "../../conexion.php";
    include "funciones.php";
    header('Content-Type: application/json');

// Leer la entrada JSON
    $input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    echo json_encode(['resultado' => false, 'message' => 'Los datos de la venta no son válidos']);
    exit;
}

$metodoPago = isset($input['metodoPago']) ? $input['metodoPago'] : '';
$metodoVuelto = isset($input['metodoVuelto']) ? $input['metodoVuelto'] : 'efectivo';
$fechaVenta = isset($input['fechaVenta']) ? trim($input['fechaVenta']) : '';
$efectivo = isset($input['efectivo']) && is_numeric($input['efectivo']) ? round((float)$input['efectivo'], 2) : null;
$tarjeta = isset($input['tarjeta']) && is_numeric($input['tarjeta']) ? round((float)$input['tarjeta'], 2) : null;
$dniCliente = isset($input['dniCliente']) ? trim((string)$input['dniCliente']) : '';
$rucCliente = isset($input['rucCliente']) ? trim((string)$input['rucCliente']) : '';
$nombreCliente = isset($input['nombreCliente']) ? trim((string)$input['nombreCliente']) : '';
$direccionCliente = isset($input['direccionCliente']) ? trim((string)$input['direccionCliente']) : '';
$telefonoCliente = isset($input['telefonoCliente']) ? trim((string)$input['telefonoCliente']) : '';
$fechaRegistroCliente = isset($input['fechaRegistroCliente']) ? trim((string)$input['fechaRegistroCliente']) : '';
$fechaLimitePago = isset($input['fechaLimitePago']) ? trim((string)$input['fechaLimitePago']) : '';

if (!in_array($metodoPago, ['efectivo', 'tarjeta', 'ambos'], true)
    || !in_array($metodoVuelto, ['efectivo', 'tarjeta'], true)
    || $fechaVenta === ''
    || $dniCliente === ''
    || $nombreCliente === ''
    || $efectivo === null
    || $tarjeta === null
    || $efectivo < 0
    || $tarjeta < 0
    || ($metodoPago === 'efectivo' && $tarjeta > 0)
    || ($metodoPago === 'tarjeta' && $efectivo > 0)) {
    echo json_encode(['resultado' => false, 'message' => 'Verifica el método y los montos de pago']);
    exit;
}
    
    $queryDetalleTemp = $conexionDB->prepare("SELECT * FROM detalle_temp");
    if (!$queryDetalleTemp || !$queryDetalleTemp->execute()) {
        echo json_encode(['resultado' => false, 'message' => 'No se pudo consultar el detalle de la venta']);
        exit;
    }
    $resultDetalleTemp = $queryDetalleTemp->get_result();
    if ($resultDetalleTemp->num_rows === 0) {
        echo json_encode(['resultado' => false, 'message' => 'No has seleccionado ningun producto']);
        exit;
    }

    $totalVenta = 0;
    $totalGanancias = 0;
    while ($producto = $resultDetalleTemp->fetch_assoc()) {
        $precioEfectivo = (isset($producto['PrecioConDescuento']) && floatval($producto['PrecioConDescuento']) > 0)
            ? floatval($producto['PrecioConDescuento'])
            : floatval($producto['precio_venta']);
        $totalVenta += $precioEfectivo * floatval($producto['cantidad']);
        $totalGanancias += floatval($producto['Ganancias']);
    }
    $queryDetalleTemp->close();
    $totalVenta = round($totalVenta, 2);
    $totalPago = round($efectivo + $tarjeta, 2);
    $vuelto = round(max(0, $totalPago - $totalVenta), 2);
    $pagoNeto = max(0, $totalPago - $vuelto);
    $saldo = round(max(0, $totalVenta - $pagoNeto), 2);
    $estadoVenta = $saldo <= 0.009 ? 'pagado' : 'pendiente';
    if ($saldo > 0.009) {
        $fechaValida = DateTime::createFromFormat('!Y-m-d', $fechaLimitePago);
        if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaLimitePago || $fechaLimitePago < date('Y-m-d')) {
            echo json_encode(['resultado' => false, 'message' => 'Ingresa una fecha límite de pago válida, igual o posterior a hoy']);
            exit;
        }
    } else {
        $fechaLimitePago = '';
    }
    if ($fechaRegistroCliente === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRegistroCliente)) {
        $fechaRegistroCliente = date('Y-m-d');
    }

    $datosCliente = [
        'dni' => $dniCliente,
        'ruc' => $rucCliente,
        'nombre' => $nombreCliente,
        'direccion' => $direccionCliente,
        'telefono' => $telefonoCliente,
        'fechaRegistro' => $fechaRegistroCliente
    ];
    procesarVenta($conexionDB, $efectivo, $tarjeta, $totalGanancias, $vuelto, $metodoVuelto, $estadoVenta, $totalVenta, $fechaVenta, $fechaLimitePago, $dniCliente, $metodoPago, $datosCliente);
?>