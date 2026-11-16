<?php
session_start();
include "../../conexion.php";
header('Content-Type: application/json');

if (empty($_SESSION['active']) || ($_SESSION['rol'] != 1 && $_SESSION['rol'] != 2)) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Acceso no autorizado']);
    exit;
}

$idCotizacion = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($idCotizacion <= 0) {
    echo json_encode(['resultado' => false, 'mensaje' => 'ID de cotización inválido']);
    exit;
}

$queryCotizacion = $conexionDB->prepare("SELECT c.IdCotizacion, c.Estado, c.VigenciaHasta, c.Observaciones, cl.Dni, cl.ruc, cl.Nombre, cl.direccion, cl.Telefono FROM cotizaciones c LEFT JOIN clientes cl ON cl.Id_Cliente = c.Cod_Cliente WHERE c.IdCotizacion = ?");
$queryCotizacion->bind_param("i", $idCotizacion);
$queryCotizacion->execute();
$cotizacion = $queryCotizacion->get_result()->fetch_assoc();
$queryCotizacion->close();

if (!$cotizacion) {
    echo json_encode(['resultado' => false, 'mensaje' => 'No se encontró la cotización']);
    exit;
}
if (in_array($cotizacion['Estado'], ['aprobada', 'anulada'], true)) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Solo se pueden editar cotizaciones no aprobadas ni anuladas']);
    exit;
}

$queryDetalle = $conexionDB->prepare("SELECT Cod_Articulo AS codArticulo, NombreArticulo AS nombreArticulo, Cantidad AS cantidad, Unidad, PrecioUnitario AS precio_venta, PorcentajeDescuento, PrecioConDescuento, FactorAplicado FROM detalle_cotizacion WHERE Cod_Cotizacion = ? ORDER BY IdDetalle");
$queryDetalle->bind_param("i", $idCotizacion);
$queryDetalle->execute();
$resultDetalle = $queryDetalle->get_result();
$detalle = [];
$correlativo = 1;
while ($item = $resultDetalle->fetch_assoc()) {
    $item['correlativo'] = $correlativo++;
    $detalle[] = $item;
}
$queryDetalle->close();

echo json_encode(['resultado' => true, 'cotizacion' => $cotizacion, 'detalle' => $detalle]);
?>