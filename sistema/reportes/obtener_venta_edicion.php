<?php
session_start();
include "../../conexion.php";
header('Content-Type: application/json');

if (empty($_SESSION['active']) || ($_SESSION['rol'] != 1 && $_SESSION['rol'] != 2)) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Acceso no autorizado']);
    exit;
}

$idVenta = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($idVenta <= 0) {
    echo json_encode(['resultado' => false, 'mensaje' => 'ID de venta inválido']);
    exit;
}

$queryVenta = $conexionDB->prepare("SELECT v.IdVenta, v.Fecha, v.dniCliente, v.Medio_Pago, v.Total, v.utilidad, v.Estado, v.efectivo, v.tarjeta, v.vuelto, v.saldo, v.Fecha_Limite_Pago, cl.Nombre AS NombreCliente, cl.ruc, cl.direccion, cl.Telefono FROM ventas v LEFT JOIN clientes cl ON cl.Dni = v.dniCliente WHERE v.IdVenta = ?");
$queryVenta->bind_param("i", $idVenta);
$queryVenta->execute();
$venta = $queryVenta->get_result()->fetch_assoc();
$queryVenta->close();

if (!$venta) {
    echo json_encode(['resultado' => false, 'mensaje' => 'No se encontró la venta']);
    exit;
}
if ($venta['Estado'] === 'anulado') {
    echo json_encode(['resultado' => false, 'mensaje' => 'No se puede editar una venta anulada']);
    exit;
}

$queryDetalle = $conexionDB->prepare("SELECT dva.Cod_Articulo, dva.nombreArticulo, dva.Cantidad, dva.Precio_Venta, dva.Precio_Compra, dva.PorcentajeDescuento, dva.PrecioConDescuento, dva.Unidad, dva.FactorAplicado FROM detalle_venta_articulos dva WHERE dva.Cod_Venta = ? ORDER BY dva.IdDetalle_Venta_Articulo");
$queryDetalle->bind_param("i", $idVenta);
$queryDetalle->execute();
$resultDetalle = $queryDetalle->get_result();
$detalle = [];
while ($item = $resultDetalle->fetch_assoc()) {
    $idArticulo = intval($item['Cod_Articulo']);
    $queryDescuentos = $conexionDB->prepare("SELECT CantidadMinima, PorcentajeDescuento FROM articulo_descuentos_cantidad WHERE Cod_Articulo = ? ORDER BY CantidadMinima ASC");
    if ($queryDescuentos) {
        $queryDescuentos->bind_param("i", $idArticulo);
        $queryDescuentos->execute();
        $resultDescuentos = $queryDescuentos->get_result();
        $item['descuentos'] = [];
        while ($descuento = $resultDescuentos->fetch_assoc()) $item['descuentos'][] = $descuento;
        $queryDescuentos->close();
    } else {
        $item['descuentos'] = [];
    }
    $detalle[] = $item;
}
$queryDetalle->close();

if (!$detalle) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Esta venta no tiene detalle de artículos editable']);
    exit;
}

echo json_encode(['resultado' => true, 'venta' => $venta, 'detalle' => $detalle]);
?>