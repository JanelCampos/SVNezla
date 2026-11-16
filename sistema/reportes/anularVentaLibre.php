<?php
session_start();
include "../../conexion.php";
header('Content-Type: application/json; charset=utf-8');

function responderAnulacionVentaLibre($resultado, $mensaje, $status = 200)
{
    http_response_code($status);
    echo json_encode(['resultado' => $resultado, 'mensaje' => $mensaje]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['idUser'])) {
    responderAnulacionVentaLibre(false, 'Solicitud no autorizada.', 403);
}

$input = json_decode(file_get_contents('php://input'), true);
$idVentaLibre = isset($input['idVentaLibre']) ? filter_var($input['idVentaLibre'], FILTER_VALIDATE_INT) : false;
if (!$idVentaLibre || $idVentaLibre < 1) {
    responderAnulacionVentaLibre(false, 'El identificador de la venta libre no es válido.', 400);
}

if (!$conexionDB->begin_transaction()) {
    responderAnulacionVentaLibre(false, 'No se pudo iniciar la anulación de la venta libre.', 500);
}

$ventaQuery = $conexionDB->prepare("
    SELECT montoVentaLibre, metodoPago, tipoIngreso
    FROM ventalibre
    WHERE idVentaLibre = ?
    FOR UPDATE
");
if (!$ventaQuery) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo consultar la venta libre.', 500);
}
$ventaQuery->bind_param("i", $idVentaLibre);
if (!$ventaQuery->execute()) {
    $ventaQuery->close();
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo consultar la venta libre.', 500);
}
$venta = $ventaQuery->get_result()->fetch_assoc();
$ventaQuery->close();
if (!$venta) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'La venta libre ya no existe o fue anulada.', 404);
}

$cajaResult = $conexionDB->query("
    SELECT totalEfectivoDia, totalTarjetaDia, totalCajaDia, utilidadDia,
           TotalEfectivo, TotalTarjeta, Total_caja, Utilidad
    FROM caja
    ORDER BY IdCaja DESC
    LIMIT 1
    FOR UPDATE
");
if (!$cajaResult || !$cajaResult->num_rows) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se encontró una caja para registrar la anulación.', 500);
}
$caja = $cajaResult->fetch_assoc();

$monto = (float)$venta['montoVentaLibre'];
$totalEfectivoDia = (float)$caja['totalEfectivoDia'];
$totalTarjetaDia = (float)$caja['totalTarjetaDia'];
$totalCajaDia = (float)$caja['totalCajaDia'] - $monto;
$utilidadDia = (float)$caja['utilidadDia'];
$totalEfectivo = (float)$caja['TotalEfectivo'];
$totalTarjeta = (float)$caja['TotalTarjeta'];
$totalCaja = (float)$caja['Total_caja'] - $monto;
$utilidad = (float)$caja['Utilidad'];

if ($venta['metodoPago'] === 'efectivo') {
    $totalEfectivoDia -= $monto;
    $totalEfectivo -= $monto;
} elseif ($venta['metodoPago'] === 'tarjeta') {
    $totalTarjetaDia -= $monto;
    $totalTarjeta -= $monto;
} else {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'El medio de pago registrado no es válido.', 400);
}

if ($venta['tipoIngreso'] === 'personal') {
    $utilidadDia -= $monto;
    $utilidad -= $monto;
}

$deleteQuery = $conexionDB->prepare("DELETE FROM ventalibre WHERE idVentaLibre = ?");
if (!$deleteQuery) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo preparar la anulación de la venta libre.', 500);
}
$deleteQuery->bind_param("i", $idVentaLibre);
if (!$deleteQuery->execute() || $deleteQuery->affected_rows !== 1) {
    $deleteQuery->close();
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo anular la venta libre.', 500);
}
$deleteQuery->close();

$actividad = 'Anular venta libre';
$usuario = (int)$_SESSION['idUser'];
$estado = 'Abierto';
$cajaQuery = $conexionDB->prepare("
    INSERT INTO caja (
        Actividad, Monto_inicial, Monto_salida, totalEfectivoDia, totalTarjetaDia, totalCajaDia,
        utilidadDia, TotalEfectivo, TotalTarjeta, Total_caja, Utilidad, Cod_Empleado, Estado
    ) VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
if (!$cajaQuery) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo preparar el ajuste de caja.', 500);
}
$cajaQuery->bind_param(
    "sdddddddddis",
    $actividad,
    $monto,
    $totalEfectivoDia,
    $totalTarjetaDia,
    $totalCajaDia,
    $utilidadDia,
    $totalEfectivo,
    $totalTarjeta,
    $totalCaja,
    $utilidad,
    $usuario,
    $estado
);
if (!$cajaQuery->execute()) {
    $cajaQuery->close();
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo registrar el ajuste en caja.', 500);
}
$cajaQuery->close();

if (!$conexionDB->commit()) {
    $conexionDB->rollback();
    responderAnulacionVentaLibre(false, 'No se pudo confirmar la anulación de la venta libre.', 500);
}

responderAnulacionVentaLibre(true, 'La venta libre ha sido anulada.');
