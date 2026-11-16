<?php
    session_start();
    include "../../conexion.php";
    include "funciones.php";

    header('Content-Type: application/json');

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        echo json_encode(['resultado' => false, 'mensaje' => 'Los datos del pago no son válidos']);
        exit;
    }

    $idVenta = isset($input['idVenta']) ? intval($input['idVenta']) : 0;
    $metodoPago = isset($input['metodoPago']) ? $input['metodoPago'] : '';
    $metodoPagoVuelto = isset($input['metodoPagoVuelto']) ? $input['metodoPagoVuelto'] : 'efectivo';
    $efectivo = isset($input['efectivo']) && is_numeric($input['efectivo']) ? round((float)$input['efectivo'], 2) : null;
    $tarjeta = isset($input['tarjeta']) && is_numeric($input['tarjeta']) ? round((float)$input['tarjeta'], 2) : null;

    if ($idVenta <= 0
        || !in_array($metodoPago, ['efectivo', 'tarjeta', 'ambos'], true)
        || !in_array($metodoPagoVuelto, ['efectivo', 'tarjeta'], true)
        || $efectivo === null
        || $tarjeta === null
        || $efectivo < 0
        || $tarjeta < 0
        || ($metodoPago === 'efectivo' && $tarjeta > 0)
        || ($metodoPago === 'tarjeta' && $efectivo > 0)
        || $efectivo + $tarjeta <= 0) {
        echo json_encode(['resultado' => false, 'mensaje' => 'Verifica el método y los montos del pago']);
        exit;
    }

    if (!$conexionDB->begin_transaction()) {
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo iniciar el registro del pago']);
        exit;
    }

    $query = $conexionDB->prepare("
        SELECT IdVenta, dniCliente, Total, Estado, saldo, efectivo, tarjeta, vuelto, utilidad
        FROM ventas
        WHERE IdVenta = ?
        FOR UPDATE
    ");
    if (!$query) {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo consultar la venta']);
        exit;
    }
    $query->bind_param("i", $idVenta);
    if (!$query->execute()) {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo consultar la venta']);
        exit;
    }

    $result = $query->get_result();
    $venta = $result->fetch_assoc();
    if (!$venta || $venta['Estado'] === 'pagado' || $venta['Estado'] === 'anulado') {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'La venta no tiene un saldo pendiente']);
        exit;
    }

    $totalVenta = round((float)$venta['Total'], 2);
    $saldoActual = round(max(0, (float)$venta['saldo']), 2);
    if ($saldoActual <= 0.009) {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'La venta no tiene un saldo pendiente']);
        exit;
    }
    $montoPago = round($efectivo + $tarjeta, 2);
    $vuelto = round(max(0, $montoPago - $saldoActual), 2);
    $pagoNeto = max(0, $montoPago - $vuelto);
    $saldoNuevo = round(max(0, $saldoActual - $pagoNeto), 2);
    $estadoVenta = $saldoNuevo <= 0.009 ? 'pagado' : 'pendiente';

    $efectivoAcumulado = round((float)$venta['efectivo'] + $efectivo, 2);
    $tarjetaAcumulada = round((float)$venta['tarjeta'] + $tarjeta, 2);
    $vueltoAcumulado = round((float)$venta['vuelto'] + $vuelto, 2);
    if ($efectivoAcumulado > 0 && $tarjetaAcumulada > 0) {
        $medioPagoAcumulado = 'ambos';
    } elseif ($tarjetaAcumulada > 0) {
        $medioPagoAcumulado = 'tarjeta';
    } else {
        $medioPagoAcumulado = 'efectivo';
    }

    $resultado = registrarVentaPendienteEnCaja(
        $conexionDB,
        $metodoPago,
        $saldoActual,
        $efectivo,
        $tarjeta,
        $vuelto,
        $metodoPagoVuelto,
        $saldoNuevo,
        (float)$venta['utilidad'],
        $estadoVenta
    );
    if ($resultado) {
        $resultado = registrarVentaPendienteEnCliente(
            $conexionDB,
            $venta['dniCliente'],
            $estadoVenta,
            $efectivo,
            $tarjeta,
            (float)$venta['utilidad'],
            $totalVenta
        );
    }
    if ($resultado) {
        $resultado = actualizarEstadoDeVenta(
            $conexionDB,
            $idVenta,
            $estadoVenta,
            $efectivoAcumulado,
            $tarjetaAcumulada,
            $vueltoAcumulado,
            $saldoNuevo,
            $medioPagoAcumulado
        );
    }

    if ($resultado && $conexionDB->commit()) {
        echo json_encode(['resultado' => true, 'mensaje' => 'Se realizó el pago de la venta']);
    } else {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo registrar el pago de la venta']);
    }
?>
