<?php
session_start();
include "../../conexion.php";
header('Content-Type: application/json');

if (empty($_SESSION['active']) || ($_SESSION['rol'] != 1 && $_SESSION['rol'] != 2)) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Acceso no autorizado']);
    exit;
}

set_exception_handler(function ($exception) use (&$conexionDB) {
    if (isset($conexionDB) && $conexionDB instanceof mysqli && !$conexionDB->connect_errno) {
        $conexionDB->rollback();
    }
    error_log('Error al actualizar venta: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo actualizar la venta. Revise los datos y vuelva a intentar.']);
});

$input = json_decode(file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];
$idVenta = isset($input['idVenta']) ? intval($input['idVenta']) : 0;
$detalle = isset($input['detalle']) && is_array($input['detalle']) ? $input['detalle'] : [];
$fechaLimitePago = isset($input['fechaLimitePago']) ? trim($input['fechaLimitePago']) : '';
$metodoVuelto = isset($input['metodoVuelto']) ? trim($input['metodoVuelto']) : 'efectivo';

function responderErrorEdicionVenta($conexionDB, $mensaje) {
    $conexionDB->rollback();
    echo json_encode(['resultado' => false, 'mensaje' => $mensaje]);
    exit;
}

if ($idVenta <= 0 || count($detalle) === 0 || count($detalle) > 100) {
    echo json_encode(['resultado' => false, 'mensaje' => 'Venta o detalle inválido']);
    exit;
}
if (!$conexionDB->begin_transaction()) {
    echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo iniciar la edición']);
    exit;
}

$queryVenta = $conexionDB->prepare("SELECT IdVenta, Fecha, dniCliente, Medio_Pago, Total, utilidad, Estado, efectivo, tarjeta, vuelto, saldo FROM ventas WHERE IdVenta = ? FOR UPDATE");
if (!$queryVenta) responderErrorEdicionVenta($conexionDB, 'No se pudo validar la venta');
$queryVenta->bind_param("i", $idVenta);
if (!$queryVenta->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar la venta');
$venta = $queryVenta->get_result()->fetch_assoc();
$queryVenta->close();
if (!$venta || $venta['Estado'] === 'anulado') responderErrorEdicionVenta($conexionDB, 'La venta no existe o está anulada');

$queryDetalleAnterior = $conexionDB->prepare("SELECT Cod_Articulo, Cantidad, Precio_Compra, Unidad, FactorAplicado FROM detalle_venta_articulos WHERE Cod_Venta = ? FOR UPDATE");
if (!$queryDetalleAnterior) responderErrorEdicionVenta($conexionDB, 'No se pudo cargar el detalle actual');
$queryDetalleAnterior->bind_param("i", $idVenta);
if (!$queryDetalleAnterior->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar el detalle actual');
$resultDetalleAnterior = $queryDetalleAnterior->get_result();
$stockAnterior = [];
$costosHistoricos = [];
while ($itemAnterior = $resultDetalleAnterior->fetch_assoc()) {
    $idArticuloAnterior = intval($itemAnterior['Cod_Articulo']);
    $factorAnterior = floatval($itemAnterior['FactorAplicado']) > 0 ? floatval($itemAnterior['FactorAplicado']) : 1;
    $cantidadAnterior = floatval($itemAnterior['Cantidad']);
    $stockAnterior[$idArticuloAnterior] = ($stockAnterior[$idArticuloAnterior] ?? 0) + $cantidadAnterior / $factorAnterior;
    $claveCosto = $idArticuloAnterior . '|' . trim($itemAnterior['Unidad'] ?? '') . '|' . number_format($factorAnterior, 4, '.', '');
    if (!isset($costosHistoricos[$claveCosto])) $costosHistoricos[$claveCosto] = ['cantidad' => 0, 'costo' => 0];
    $costosHistoricos[$claveCosto]['cantidad'] += $cantidadAnterior;
    $costosHistoricos[$claveCosto]['costo'] += $cantidadAnterior * floatval($itemAnterior['Precio_Compra']);
}
$queryDetalleAnterior->close();
if (!$stockAnterior) responderErrorEdicionVenta($conexionDB, 'La venta no tiene artículos de inventario que puedan editarse');
foreach ($costosHistoricos as &$costoHistorico) {
    $costoHistorico = $costoHistorico['cantidad'] > 0 ? $costoHistorico['costo'] / $costoHistorico['cantidad'] : 0;
}
unset($costoHistorico);

$articulosEditados = [];
$stockNuevo = [];
$totalVenta = 0;
$utilidadVenta = 0;
foreach ($detalle as $item) {
    if (!is_array($item)) responderErrorEdicionVenta($conexionDB, 'El detalle de venta no es válido');
    $idArticulo = isset($item['Cod_Articulo']) ? intval($item['Cod_Articulo']) : (isset($item['codArticulo']) ? intval($item['codArticulo']) : 0);
    $cantidad = isset($item['cantidad']) ? floatval($item['cantidad']) : 0;
    $precioUnitario = isset($item['precio_venta']) ? floatval($item['precio_venta']) : 0;
    $porcentajeDescuento = isset($item['PorcentajeDescuento']) ? floatval($item['PorcentajeDescuento']) : 0;
    $factor = isset($item['FactorAplicado']) ? floatval($item['FactorAplicado']) : 1;
    $unidad = isset($item['Unidad']) ? trim($item['Unidad']) : '';
    if ($idArticulo <= 0 || !is_finite($cantidad) || $cantidad <= 0 || !is_finite($precioUnitario) || $precioUnitario <= 0 || !is_finite($factor) || $factor <= 0 || !is_finite($porcentajeDescuento) || $porcentajeDescuento < 0 || $porcentajeDescuento > 100 || $unidad === '') {
        responderErrorEdicionVenta($conexionDB, 'Hay productos con cantidad, precio, unidad o descuento inválidos');
    }

    $queryArticulo = $conexionDB->prepare("SELECT IdArticulo, Nombre, Cantidad, Precio_Compra, Precio_Minimo, Unidad_Presentacion AS Unidad_Base FROM articulos WHERE IdArticulo = ? FOR UPDATE");
    if (!$queryArticulo) responderErrorEdicionVenta($conexionDB, 'No se pudo validar el catálogo de artículos');
    $queryArticulo->bind_param("i", $idArticulo);
    if (!$queryArticulo->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar un artículo');
    $articulo = $queryArticulo->get_result()->fetch_assoc();
    $queryArticulo->close();
    if (!$articulo) responderErrorEdicionVenta($conexionDB, 'Uno de los artículos ya no existe');

    $unidadValida = false;
    $precioMinimo = floatval($articulo['Precio_Minimo'] ?? 0);
    $queryUnidad = $conexionDB->prepare("SELECT Unidad, FactorEquivalencia, PrecioMinimo FROM articulo_unidades WHERE Cod_Articulo = ? AND Unidad = ? LIMIT 1");
    if (!$queryUnidad) responderErrorEdicionVenta($conexionDB, 'No se pudo validar la unidad del artículo');
    $queryUnidad->bind_param("is", $idArticulo, $unidad);
    if (!$queryUnidad->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar la unidad del artículo');
    $unidadCatalogo = $queryUnidad->get_result()->fetch_assoc();
    $queryUnidad->close();
    if ($unidadCatalogo && abs(floatval($unidadCatalogo['FactorEquivalencia']) - $factor) < 0.0001) {
        $unidadValida = true;
        $precioMinimo = max($precioMinimo, floatval($unidadCatalogo['PrecioMinimo'] ?? 0));
    }
    $unidadBase = !empty($articulo['Unidad_Base']) ? $articulo['Unidad_Base'] : 'unidad';
    if (!$unidadValida && abs($factor - 1) < 0.0001 && ($unidad === $unidadBase || $unidad === 'unidad')) {
        $unidadValida = true;
    }
    if (!$unidadValida) responderErrorEdicionVenta($conexionDB, 'La unidad o su factor de conversión ya no coincide con el catálogo');

    $descuentoEsperado = 0;
    $cantidadBase = $cantidad / $factor;
    $queryDescuentos = $conexionDB->prepare("SELECT CantidadMinima, PorcentajeDescuento FROM articulo_descuentos_cantidad WHERE Cod_Articulo = ? ORDER BY CantidadMinima ASC");
    if (!$queryDescuentos) responderErrorEdicionVenta($conexionDB, 'No se pudieron validar los descuentos del artículo');
    $queryDescuentos->bind_param("i", $idArticulo);
    if (!$queryDescuentos->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudieron consultar los descuentos del artículo');
    $resultDescuentos = $queryDescuentos->get_result();
    while ($descuento = $resultDescuentos->fetch_assoc()) {
        if ($cantidadBase >= floatval($descuento['CantidadMinima'])) $descuentoEsperado = floatval($descuento['PorcentajeDescuento']);
    }
    $queryDescuentos->close();
    if ($porcentajeDescuento > 0 && abs($porcentajeDescuento - $descuentoEsperado) > 0.01) {
        responderErrorEdicionVenta($conexionDB, 'El descuento indicado no corresponde al descuento escalonado del artículo');
    }

    $precioConDescuento = round($precioUnitario * (1 - $porcentajeDescuento / 100), 2);
    // if ($precioConDescuento <= 0 || ($precioMinimo > 0 && $precioConDescuento < $precioMinimo)) {
    //     responderErrorEdicionVenta($conexionDB, 'El precio aplicado está por debajo del mínimo permitido');
    // }

    $stockNuevo[$idArticulo] = ($stockNuevo[$idArticulo] ?? 0) + $cantidadBase;
    $claveCosto = $idArticulo . '|' . $unidad . '|' . number_format($factor, 4, '.', '');
    $precioCompraUnitario = isset($costosHistoricos[$claveCosto]) ? $costosHistoricos[$claveCosto] : floatval($articulo['Precio_Compra']) / $factor;
    $subtotal = round($precioConDescuento * $cantidad, 2);
    $ganancia = round(($precioConDescuento - $precioCompraUnitario) * $cantidad, 2);
    $totalVenta += $subtotal;
    $utilidadVenta += $ganancia;
    $articulosEditados[] = [
        'id' => $idArticulo,
        'nombre' => $articulo['Nombre'],
        'cantidad' => $cantidad,
        'precio_compra' => $precioCompraUnitario,
        'precio' => $precioUnitario,
        'descuento' => $porcentajeDescuento,
        'precio_descuento' => $precioConDescuento,
        'subtotal' => $subtotal,
        'ganancia' => $ganancia,
        'unidad' => $unidad,
        'factor' => $factor
    ];
}
$totalVenta = round($totalVenta, 2);
$utilidadVenta = round($utilidadVenta, 2);

$efectivoVenta = floatval($venta['efectivo']);
$tarjetaVenta = floatval($venta['tarjeta']);
$vueltoVenta = floatval($venta['vuelto']);
$metodoPagoVenta = $venta['Medio_Pago'];
$pagado = round(max(0, $efectivoVenta + $tarjetaVenta - $vueltoVenta), 2);
$metodoDevolucion = $pagado > $totalVenta + 0.009 ? $metodoVuelto : '';
if ($metodoDevolucion !== '' && !in_array($metodoDevolucion, ['efectivo', 'tarjeta'], true)) {
    responderErrorEdicionVenta($conexionDB, 'Selecciona un método de devolución válido');
}
$devolucionAdicional = round(max(0, $pagado - $totalVenta), 2);
if ($devolucionAdicional > 0) {
    $vueltoVenta = round($vueltoVenta + $devolucionAdicional, 2);
}
$pagadoNuevo = round(max(0, $efectivoVenta + $tarjetaVenta - $vueltoVenta), 2);
$saldo = round(max(0, $totalVenta - $pagadoNuevo), 2);
$estadoNuevo = $saldo <= 0.009 ? 'pagado' : 'pendiente';
if ($estadoNuevo === 'pendiente') {
    $fechaValida = DateTime::createFromFormat('!Y-m-d', $fechaLimitePago);
    if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaLimitePago) {
        responderErrorEdicionVenta($conexionDB, 'Ingresa una fecha límite de pago válida');
    }
} else {
    $fechaLimitePago = null;
}

foreach (array_unique(array_merge(array_keys($stockAnterior), array_keys($stockNuevo))) as $idArticulo) {
    $queryStock = $conexionDB->prepare("SELECT Cantidad FROM articulos WHERE IdArticulo = ? FOR UPDATE");
    if (!$queryStock) responderErrorEdicionVenta($conexionDB, 'No se pudo verificar el stock de un artículo');
    $queryStock->bind_param("i", $idArticulo);
    if (!$queryStock->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar el stock de un artículo');
    $cantidadActual = $queryStock->get_result()->fetch_assoc();
    $queryStock->close();
    if (!$cantidadActual) responderErrorEdicionVenta($conexionDB, 'No se pudo verificar el stock de un artículo');
    $cantidadFinal = floatval($cantidadActual['Cantidad']) + ($stockAnterior[$idArticulo] ?? 0) - ($stockNuevo[$idArticulo] ?? 0);
    if ($cantidadFinal < -0.0001) responderErrorEdicionVenta($conexionDB, 'Stock insuficiente para completar la edición');
    $queryActualizarStock = $conexionDB->prepare("UPDATE articulos SET Cantidad = ? WHERE IdArticulo = ?");
    $cantidadFinal = max(0, $cantidadFinal);
    $queryActualizarStock->bind_param("di", $cantidadFinal, $idArticulo);
    if (!$queryActualizarStock->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo actualizar el stock');
    $queryActualizarStock->close();
}

$queryBorrarDetalle = $conexionDB->prepare("DELETE FROM detalle_venta_articulos WHERE Cod_Venta = ?");
$queryBorrarFactura = $conexionDB->prepare("DELETE FROM detallefactura WHERE idVenta = ?");
if (!$queryBorrarDetalle || !$queryBorrarFactura) responderErrorEdicionVenta($conexionDB, 'No se pudo preparar el reemplazo del detalle');
$queryBorrarDetalle->bind_param("i", $idVenta);
$queryBorrarFactura->bind_param("i", $idVenta);
if (!$queryBorrarDetalle->execute() || !$queryBorrarFactura->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo reemplazar el detalle de venta');
$queryBorrarDetalle->close();
$queryBorrarFactura->close();

$queryInsertDetalle = $conexionDB->prepare("INSERT INTO detalle_venta_articulos (Cod_Venta, Cod_Articulo, nombreArticulo, Cantidad, Precio_Compra, Precio_Venta, Ganancias, Total, Unidad, FactorAplicado, PorcentajeDescuento, PrecioConDescuento) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$queryInsertFactura = $conexionDB->prepare("INSERT INTO detallefactura (idVenta, codArticulo, Cantidad, precio_venta, Medio_Pago, Unidad, FactorAplicado, PorcentajeDescuento, PrecioConDescuento) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
if (!$queryInsertDetalle || !$queryInsertFactura) responderErrorEdicionVenta($conexionDB, 'No se pudo preparar el detalle de venta');
foreach ($articulosEditados as $item) {
    $queryInsertDetalle->bind_param("iisdddddsddd", $idVenta, $item['id'], $item['nombre'], $item['cantidad'], $item['precio_compra'], $item['precio'], $item['ganancia'], $item['subtotal'], $item['unidad'], $item['factor'], $item['descuento'], $item['precio_descuento']);
    $queryInsertFactura->bind_param("iiddssddd", $idVenta, $item['id'], $item['cantidad'], $item['precio_descuento'], $metodoPagoVenta, $item['unidad'], $item['factor'], $item['descuento'], $item['precio_descuento']);
    if (!$queryInsertDetalle->execute() || !$queryInsertFactura->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo guardar el nuevo detalle');
}
$queryInsertDetalle->close();
$queryInsertFactura->close();

$queryActualizarVenta = $conexionDB->prepare("UPDATE ventas SET Total = ?, utilidad = ?, Estado = ?, saldo = ?, efectivo = ?, tarjeta = ?, vuelto = ?, Fecha_Limite_Pago = ?, Medio_Pago = ? WHERE IdVenta = ?");
if (!$queryActualizarVenta) responderErrorEdicionVenta($conexionDB, 'No se pudo actualizar la cabecera de venta');
$queryActualizarVenta->bind_param("ddsddddssi", $totalVenta, $utilidadVenta, $estadoNuevo, $saldo, $efectivoVenta, $tarjetaVenta, $vueltoVenta, $fechaLimitePago, $metodoPagoVenta, $idVenta);
if (!$queryActualizarVenta->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo actualizar la cabecera de venta');
$queryActualizarVenta->close();

$aporteClienteAnterior = $venta['Estado'] === 'pagado' ? floatval($venta['Total']) : 0;
$gananciaClienteAnterior = $venta['Estado'] === 'pagado' ? floatval($venta['utilidad']) : 0;
$aporteClienteNuevo = $estadoNuevo === 'pagado' ? $totalVenta : 0;
$gananciaClienteNueva = $estadoNuevo === 'pagado' ? $utilidadVenta : 0;
$diferenciaCliente = $aporteClienteNuevo - $aporteClienteAnterior;
$diferenciaGananciaCliente = $gananciaClienteNueva - $gananciaClienteAnterior;
$queryCliente = $conexionDB->prepare("UPDATE clientes SET montoCompras = COALESCE(montoCompras, 0) + ?, gananciaGenerada = COALESCE(gananciaGenerada, 0) + ? WHERE Dni = ?");
if (!$queryCliente) responderErrorEdicionVenta($conexionDB, 'No se pudieron ajustar los acumulados del cliente');
$queryCliente->bind_param("ddi", $diferenciaCliente, $diferenciaGananciaCliente, $venta['dniCliente']);
if (!$queryCliente->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudieron ajustar los acumulados del cliente');
$queryCliente->close();

$ajusteUtilidadCaja = $gananciaClienteNueva - $gananciaClienteAnterior;
if (abs($ajusteUtilidadCaja) > 0.001 || $devolucionAdicional > 0.001) {
    $queryCaja = $conexionDB->prepare("SELECT totalEfectivoDia, totalTarjetaDia, totalCajaDia, utilidadDia, TotalEfectivo, TotalTarjeta, Total_caja, Utilidad, Estado FROM caja ORDER BY IdCaja DESC LIMIT 1 FOR UPDATE");
    if (!$queryCaja) responderErrorEdicionVenta($conexionDB, 'No se pudo ajustar la utilidad de caja');
    if (!$queryCaja->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo consultar la caja');
    $caja = $queryCaja->get_result()->fetch_assoc();
    $queryCaja->close();
    if (!$caja) responderErrorEdicionVenta($conexionDB, 'No se encontró un registro de caja para ajustar la utilidad');
    $actividad = 'Ajuste por edición de venta #' . $idVenta;
    $ajusteEfectivo = $metodoDevolucion === 'efectivo' ? -$devolucionAdicional : 0;
    $ajusteTarjeta = $metodoDevolucion === 'tarjeta' ? -$devolucionAdicional : 0;
    $totalEfectivoDia = floatval($caja['totalEfectivoDia']) + $ajusteEfectivo;
    $totalTarjetaDia = floatval($caja['totalTarjetaDia']) + $ajusteTarjeta;
    $totalEfectivo = floatval($caja['TotalEfectivo']) + $ajusteEfectivo;
    $totalTarjeta = floatval($caja['TotalTarjeta']) + $ajusteTarjeta;
    $totalCajaDia = floatval($caja['totalCajaDia']) - $devolucionAdicional;
    $totalCaja = floatval($caja['Total_caja']) - $devolucionAdicional;
    $montoInicial = 0;
    $montoSalida = $devolucionAdicional;
    $utilidadDia = floatval($caja['utilidadDia']) + $ajusteUtilidadCaja;
    $utilidadTotal = floatval($caja['Utilidad']) + $ajusteUtilidadCaja;
    $usuario = intval($_SESSION['idUser']);
    $estadoCaja = $caja['Estado'];
    $queryRegistrarAjuste = $conexionDB->prepare("INSERT INTO caja (Actividad, Monto_inicial, Monto_salida, totalEfectivoDia, totalTarjetaDia, totalCajaDia, utilidadDia, TotalEfectivo, TotalTarjeta, Total_caja, Utilidad, Cod_Empleado, Estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$queryRegistrarAjuste) responderErrorEdicionVenta($conexionDB, 'No se pudo registrar el ajuste de utilidad');
    $queryRegistrarAjuste->bind_param("sddddddddddis", $actividad, $montoInicial, $montoSalida, $totalEfectivoDia, $totalTarjetaDia, $totalCajaDia, $utilidadDia, $totalEfectivo, $totalTarjeta, $totalCaja, $utilidadTotal, $usuario, $estadoCaja);
    if (!$queryRegistrarAjuste->execute()) responderErrorEdicionVenta($conexionDB, 'No se pudo registrar el ajuste de utilidad');
    $queryRegistrarAjuste->close();
}

if (!$conexionDB->commit()) responderErrorEdicionVenta($conexionDB, 'No se pudieron confirmar los cambios');
echo json_encode(['resultado' => true, 'mensaje' => 'Venta actualizada. Stock, saldo y utilidad fueron recalculados.']);
?>