<?php 
    session_start();
    include "../../conexion.php";

    $idVentaEditar = isset($_GET['editar']) ? intval($_GET['editar']) : 0;
    if ($idVentaEditar <= 0) {
        $query = $conexionDB->prepare("
            SELECT codArticulo, cantidad, FactorAplicado
            FROM detalle_temp
        ");
        if ($query && $query->execute()) {
            $result = $query->get_result();
            while ($producto = $result->fetch_assoc()) {
                $codArticulo = $producto['codArticulo'];
                $cantidad = floatval($producto['cantidad']);
                $factor = floatval(isset($producto['FactorAplicado']) ? $producto['FactorAplicado'] : 1);
                $cantidadDevolver = $factor > 0 ? $cantidad / $factor : $cantidad;

                $query_update = $conexionDB->prepare("
                    UPDATE articulos
                    SET Cantidad = Cantidad + ?
                    WHERE IdArticulo = ?
                ");
                if ($query_update) {
                    $query_update->bind_param("di", $cantidadDevolver, $codArticulo);
                    $query_update->execute();
                    $query_update->close();
                }
            }
            $query->close();
        }
        $conexionDB->query("DELETE FROM detalle_temp");
    }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include "../includes/scripts_2.php"; ?>
    <?php include "../includes/title.php"; ?>
    <link rel="stylesheet" href="estilos/estilos.css">
</head>
<body>
    <?php include "../includes/header_2.php"; ?>
    <div id="rol" data-rol="<?= $_SESSION['rol']; ?>"></div>
    <script>window._idVentaEditar = <?= $idVentaEditar; ?>;</script>
    <?php
        $usuario = $_SESSION['idUser'];
        $query = mysqli_query($conexionDB, "SELECT Estado, IdCaja FROM caja WHERE IdCaja = (SELECT MAX(IdCaja) FROM caja)");
        $resultado = mysqli_fetch_array($query);
        $estado = $resultado['Estado'];
        mysqli_close($conexionDB);
        // $row = mysqli_num_rows($query);
        // if($row > 0){
        //     $estado = $resultado['Estado'];
        // }else{
        //     $estado = "Cerrado";
        // }
        if($estado == 'Abierto' || $idVentaEditar > 0){
    ?>
    <div class="container-fluid" style="padding-top: 110px;">
        <div class="row g-3">
            <div class="col-lg-2 col-md-6">
                <div class="card shadow-sm h-100 bg-white">
                    <div class="card-header text-center">
                        <h5 class="mb-0"><?= $idVentaEditar > 0 ? 'Cliente de la venta' : 'Datos del cliente'; ?></h5>
                    </div>
                    <div class="card-body">
                        <form action="" class="form_venta">
                            <input type="hidden" id="idCliente" name="idCliente">
                            <?php if(!empty($_REQUEST['dni'])){ 
                                $dni = $_REQUEST['dni'];    
                            ?>
                                <label for="dniCliente">Dni:</label>
                                <input type="number" id="dniCliente" value="<?php echo $dni; ?>" name="dniCliente" oninput="limitarDigitos(this,8)">
                            <?php }else { ?>
                                <label for="dniCliente">Dni:</label>
                                <input type="number" id="dniCliente" name="dniCliente" oninput="limitarDigitos(this,8)">
                            <?php } ?>
                            <label for="rucCliente">RUC:</label>
                            <input type="number" id="rucCliente" name="rucCliente" oninput="limitarDigitos(this,11)">
                            <label for="nombreCliente">Nombre:</label>
                            <input type="text" id="nombreCliente" name="nombreCliente">
                            <label for="direccionCliente">Dirección:</label>
                            <input type="text" id="direccionCliente" name="direccionCliente">
                            <label for="telefonoCliente">Telofono:</label>
                            <input type="number" id="telefonoCliente" name="telefonoCliente" oninput="limitarDigitos(this,9)">
                            <label for="fechaRegistroCliente">Fecha de registro:</label>
                            <input type="date" id="fechaRegistroCliente" name="fechaRegistroCliente" value="<?php echo date('Y-m-d'); ?>">
                            <br>
                            <?php if ($idVentaEditar <= 0) { ?>
                                <button class="btn btn-secondary" type="button" onclick="limpiarClienteVenta()">Limpiar cliente</button>
                            <?php } ?>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card shadow-sm h-100 bg-white">
                    <div class="card-header text-center">
                        <h5 class="mb-0">Buscar producto</h5>
                    </div>
                    <div class="card-body">
                        <form action="" class="form_venta">
                            <label for="palabraClave">Buscar producto(nombre/C. barra)</label>
                            <input type="text" id="palabraClave" name="palabraClave">
                            <div id="resultados" class="list-group overflow-auto mt-2" style="max-height:28rem;"></div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-5 col-md-6">
                <div class="card shadow-sm h-100 bg-white">
                    <div class="card-header text-center">
                        <h5 class="mb-0"><?= $idVentaEditar > 0 ? 'Editar venta #' . $idVentaEditar : 'Detalle de la venta'; ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-sm">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Cant.</th>
                                        <th>Precio</th>
                                        <th>Dto%</th>
                                        <th>Sub Total</th>
                                        <th>Acción</th>
                                    </tr>
                                </thead>
                                <tbody id="datosVenta">
                                </tbody>  
                            </table>
                        </div>                      
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-6">
                <div class="card shadow-sm h-100 bg-white">
                    <div class="card-header text-center">
                        <h5 class="mb-0">Pago</h5>
                    </div>
                    <div class="card-body">
                        <form action="" method="post" class="form_venta">
                            <?php if ($idVentaEditar > 0) { ?>
                                <p id="avisoPagoEdicion" class="alert alert-info py-2 small">Cargando datos de pago...</p>
                            <?php } ?>
                            <?php if ($idVentaEditar > 0) { ?>
                                <div class="mb-2">
                                    <label for="pagoEdicion">Pagado:</label>
                                    <input type="text" id="pagoEdicion" class="form-control form-control-sm" readonly>
                                </div>
                                <div class="mb-2">
                                    <label for="saldoEdicion">Saldo:</label>
                                    <input type="text" id="saldoEdicion" class="form-control form-control-sm" readonly>
                                </div>
                                <div class="mb-2">
                                    <label for="estadoEdicion">Estado:</label>
                                    <input type="text" id="estadoEdicion" class="form-control form-control-sm" readonly>
                                </div>
                                <div id="fechaLimitePagoEdicionContainer" class="mb-2" style="display:none;">
                                    <label for="fechaLimitePagoEdicion">Fecha límite de pago:</label>
                                    <input type="date" id="fechaLimitePagoEdicion" class="form-control form-control-sm">
                                </div>
                                <div id="devolucionEdicionContainer" class="mb-2" style="display:none;">
                                    <label for="devolucionEdicion">Devolución:</label>
                                    <input type="text" id="devolucionEdicion" class="form-control form-control-sm" readonly>
                                </div>
                                <div id="metodoVueltoContainer" style="display:none;">
                                    <label for="metodoVuelto">Método de devolución</label>
                                    <select name="metodoVuelto" id="metodoVuelto" class="form-select form-select-sm">
                                        <option value="efectivo" selected>Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                    </select>
                                </div>
                            <?php } else { ?>
                                <div id="metodoPagoContainer">
                                    <label for="metodoPago">Metodo de pago</label>
                                    <select name="metodoPago" id="metodoPago">
                                        <option value="efectivo" selected>Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                        <option value="ambos">Ambos</option>
                                    </select>
                                </div>
                                <div id="montoEfectivo">
                                    <label for="efectivo">Monto efectivo: </label>
                                    <input type="number" name="efectivo" id="efectivo" step="0.01">
                                </div>
                                <div id="montoTarjeta">
                                    <label for="tarjeta">Monto tarjeta: </label>
                                    <input type="number" name="tarjeta" id="tarjeta" step="0.01">
                                </div>
                                <div id="saldoContainer" class="mb-2">
                                    <label for="saldo">Saldo: </label>
                                    <input type="number" name="saldo" id="saldo" class="form-control" readonly value="0.00">
                                </div>
                                <div id="fechaLimitePagoContainer" class="mb-2" style="display:none;">
                                    <label for="fechaLimitePago">Fecha límite de pago:</label>
                                    <input type="date" name="fechaLimitePago" id="fechaLimitePago" class="form-control" min="<?php echo date('Y-m-d');  ?>" >
                                </div>
                                <div id="vueltoContainer">
                                    <label for="vuelto">Vuelto: </label>
                                    <input type="number" name="vuelto" id="vuelto" readonly value="0.00">
                                </div>
                                <div id="metodoVueltoContainer">
                                    <label for="metodoVuelto">M. vuelto</label>
                                    <select name="metodoVuelto" id="metodoVuelto">
                                        <option value="efectivo" selected>Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                    </select>
                                </div>
                                <label for="fechaVenta">Fecha: </label>
                                <input type="datetime-local" name="fechaVenta" id="fechaVenta" value="<?php echo date('Y-m-d H:i'); ?>">
                            <?php } ?>
                            <br>
                            <button class="btn btn-primary" type="button" onclick="procesarVenta()"><?= $idVentaEditar > 0 ? 'Guardar cambios' : 'Procesar'; ?></button>
                            <?php if ($idVentaEditar > 0) { ?>
                                <a href="../reportes/ventas.php" class="btn btn-secondary">Cancelar</a>
                            <?php } else { ?>
                                <button class="btn btn-secondary" type="button" onclick="limpiarVenta()">Anular</button>
                            <?php } ?>
                        </form>
                    </div>
                </div>
            </div>
        </div> 
    </div>
    <?php } else { ?>
        <div id="container">
            <div class="data_delete">
                <i class="fas fa-cash-register fa-7x" style="color: #e66262"></i>
                <br>
                <h1 style="color: #ff1a1a; font-size: 25px;">DEBE ABRIR CAJA PARA INICIAR LA VENTA</h1>
                    <br><br>
                    <button class="btn_save" type="button" onclick="mostrarFormulario('abrirCaja', <?php echo $usuario; ?>)">Abrir caja</button>                        
            </div>
        </div>
    <?php } ?>
    
    <div id="abrirCaja" class="modal fade" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Abrir caja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="idAbrirCaja" name="idAbrirCaja">
                    <div class="mb-3">
                        <label for="montoAbrirCaja">Monto inicial</label>
                        <input type="number" id="montoAbrirCaja" name="montoAbrirCaja" step="0.01" placeholder="Ingrese el monto inicial">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary" type="button" onclick="abrirCajaDeOtraPagina()">Confirmar</button>
                    <button class="btn btn-secondary" type="button" onclick="ocultarFormulario('abrirCaja')">Cancelar</button>
                </div>
            </div>
        </div>
    </div>

    <div id="añadirProducto" class="modal fade" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Añadir articulo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="idProducto" name="idProducto">
                    <input type="hidden" id="factorAplicado" name="factorAplicado" value="1">
                    <input type="hidden" id="porcentajeDescuentoAplicado" name="porcentajeDescuentoAplicado" value="0">
                    <input type="hidden" id="precioMinimoArticulo" name="precioMinimoArticulo" value="0">
                    <input type="hidden" id="unidadSeleccionada" name="unidadSeleccionada" value="">
                    <input type="hidden" id="cantidadActual" name="cantidadActual" value="">
                    <div class="row g-2 mb-3">
                        <div class="col-md-3">
                            <label for="codigoBarra" class="form-label">Codigo de baras</label>
                            <input type="text" id="codigoBarra" name="codigoBarra" class="form-control" readonly>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreProducto" class="form-label">Nombre del producto</label>
                            <input type="text" id="nombreProducto" name="nombreProducto" class="form-control" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="marcaProducto" class="form-label">Marca</label>
                            <input type="text" id="marcaProducto" name="marcaProducto" class="form-control" readonly>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="stockProducto" class="form-label">Stock disponible</label>
                            <input type="number" id="stockProducto" name="stockProducto" class="form-control" readonly>
                        </div>
                        <div class="col-md-6">
                            <label for="unidadCompra" class="form-label">Unidad de compra</label>
                            <input type="number" id="unidadCompra" name="unidadCompra" class="form-control" readonly>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="unidadVenta" class="form-label">Unidad de venta</label>
                            <select id="unidadVenta" name="unidadVenta" class="form-select" onchange="cambiarUnidadVenta()">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="precioMinimoMostrar" class="form-label">Precio mínimo</label>
                            <input type="number" id="precioMinimoMostrar" name="precioMinimoMostrar" class="form-control" readonly>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="precioVenta" class="form-label">Precio de venta (UdM)</label>
                            <input type="number" id="precioVenta" name="precioVenta" step="0.01" class="form-control" required oninput="calcularDescuentoVenta()">
                        </div>
                        <div class="col-md-6">
                            <label for="stockVenta" class="form-label">Cantidad a vender</label>
                            <input type="number" id="stockVenta" name="stockVenta" required value="1" min="0.01" step="0.01" class="form-control" oninput="calcularDescuentoVenta()">
                        </div>
                    </div>
                    <div id="equivalenteVentaInfo" class="mb-3 small text-muted fw-semibold" style="display:none;"></div>
                    <div class="card bg-light mb-3">
                        <div class="card-header py-2">
                            <strong>Previsualización de descuentos y totales</strong>
                        </div>
                        <div class="card-body py-2">
                            <div class="row g-2 text-sm">
                                <div class="col-md-4">
                                    <label class="form-label mb-1">Descuento aplicable</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="descuentoMostrar" class="form-control" readonly value="0">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1">Precio c/descuento</label>
                                    <input type="number" id="precioConDescuentoMostrar" class="form-control form-control-sm" readonly step="0.01">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1">Subtotal</label>
                                    <input type="text" id="subTotalMostrar" class="form-control form-control-sm" readonly>
                                </div>
                            </div>
                            <div id="infoDescuentosEscalonados" class="mt-2 text-muted small"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="form-check form-switch">
                        <label class="form-check-label" for="aplicarDescuento">
                            Aplicar Descuento
                        </label>
                        <input class="form-check-input" type="checkbox" value="" id="aplicarDescuento" switch onchange="calcularDescuentoVenta()">
                    </div>
                    <button class="btn btn-primary" type="button" onclick="añadirProducto()">Añadir</button>
                    <button class="btn btn-secondary" type="button" onclick="ocultarFormulario('añadirProducto')">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
    <?php if ($idVentaEditar > 0) { ?>
    <script>
        window._detalleVentaEditar = [];

        function escaparTextoVenta(valor) {
            return String(valor == null ? '' : valor).replace(/[&<>"']/g, caracter => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[caracter]));
        }

        function cargarVentaParaEditar() {
            fetch('../reportes/obtener_venta_edicion.php?id=' + encodeURIComponent(window._idVentaEditar))
                .then(response => response.json())
                .then(resp => {
                    if (!resp.resultado) throw new Error(resp.mensaje || 'No se pudo cargar la venta');
                    const venta = resp.venta;
                    window._totalVentaOriginal = Number(venta.Total || 0);
                    window._estadoVentaOriginal = venta.Estado === 'saldo' ? 'pendiente' : venta.Estado;
                    window._medioPagoOriginal = venta.Medio_Pago || 'efectivo';
                    window._fechaLimitePagoOriginal = venta.Fecha_Limite_Pago || '';
                    document.getElementById('fechaLimitePagoEdicion').value = window._fechaLimitePagoOriginal;
                    const dni = document.getElementById('dniCliente');
                    dni.value = venta.dniCliente || '';
                    dni.disabled = true;
                    const nombre = document.getElementById('nombreCliente');
                    nombre.value = venta.NombreCliente || '';
                    nombre.disabled = true;
                    document.getElementById('rucCliente').value = venta.ruc || '';
                    document.getElementById('rucCliente').disabled = true;
                    document.getElementById('direccionCliente').value = venta.direccion || '';
                    document.getElementById('direccionCliente').disabled = true;
                    document.getElementById('telefonoCliente').value = venta.Telefono || '';
                    document.getElementById('telefonoCliente').disabled = true;
                    document.getElementById('fechaRegistroCliente').disabled = true;
                    const botonRegistrarCliente = document.getElementById('registrarCliente');
                    if (botonRegistrarCliente) botonRegistrarCliente.classList.add('d-none');
                    window._stockOriginalVenta = {};
                    window._detalleVentaEditar = resp.detalle.map(item => ({
                        Cod_Articulo: Number(item.Cod_Articulo),
                        nombreArticulo: item.nombreArticulo,
                        cantidad: Number(item.Cantidad),
                        precio_venta: Number(item.Precio_Venta),
                        PorcentajeDescuento: Number(item.PorcentajeDescuento) || 0,
                        PrecioConDescuento: Number(item.PrecioConDescuento) || Number(item.Precio_Venta),
                        aplicarDescuento: Number(item.PorcentajeDescuento) > 0,
                        Unidad: item.Unidad || 'unidad',
                        FactorAplicado: Number(item.FactorAplicado) || 1,
                        descuentos: item.descuentos || []
                    }));
                    window._detalleVentaEditar.forEach(item => {
                        const id = item.Cod_Articulo;
                        window._stockOriginalVenta[id] = (window._stockOriginalVenta[id] || 0) + item.cantidad / item.FactorAplicado;
                    });
                    window._ventaPagadaOriginal = Math.max(0,
                        Number(venta.efectivo || 0) + Number(venta.tarjeta || 0) - Number(venta.vuelto || 0)
                    );
                    renderDetalleVentaEdicion();
                })
                .catch(error => mostrarAlertaErrorTiempo(error.message));
        }

        function renderDetalleVentaEdicion() {
            let total = 0;
            let html = '';
            window._detalleVentaEditar.forEach((item, indice) => {
                const precio = Number(item.PrecioConDescuento || item.precio_venta);
                const subtotal = Number((Number(item.cantidad) * precio).toFixed(2));
                total += subtotal;
                html += '<tr><td>' + escaparTextoVenta(item.nombreArticulo) + '</td>'
                    + '<td><input type="number" min="0.01" step="0.01" class="form-control form-control-sm" style="max-width:100px" value="' + item.cantidad + '" onchange="cambiarCantidadVentaEdicion(' + indice + ', this.value)"></td>'
                    + '<td>S/. ' + precio.toFixed(2) + '</td><td>' + (item.PorcentajeDescuento > 0 ? Number(item.PorcentajeDescuento).toFixed(1) + '%' : '-') + '</td>'
                    + '<td>S/. ' + subtotal.toFixed(2) + '</td><td><button class="btn btn-danger btn-sm" type="button" onclick="quitarProductoVentaEdicion(' + indice + ')"><i class="far fa-trash-alt"></i></button></td></tr>';
            });
            total = Number(total.toFixed(2));
            const montoPagado = Number(window._ventaPagadaOriginal || 0);
            const saldoNuevo = Math.max(0, total - montoPagado);
            const devolucion = Math.max(0, montoPagado - total);
            const estadoNuevo = saldoNuevo <= 0.009 ? 'pagado' : 'pendiente';
            window._saldoEdicionActual = saldoNuevo;
            html += '<tr><td colspan="4" class="text-end"><strong>Total venta</strong></td><td id="totalVenta" data-total="' + total.toFixed(2) + '"><strong>S/. ' + total.toFixed(2) + '</strong></td><td></td></tr>';
            document.getElementById('datosVenta').innerHTML = html;
            document.getElementById('pagoEdicion').value = 'S/. ' + montoPagado.toFixed(2);
            document.getElementById('saldoEdicion').value = 'S/. ' + saldoNuevo.toFixed(2);
            document.getElementById('estadoEdicion').value = estadoNuevo;
            const fechaLimiteEdicion = document.getElementById('fechaLimitePagoEdicion');
            const fechaLimiteEdicionContainer = document.getElementById('fechaLimitePagoEdicionContainer');
            fechaLimiteEdicionContainer.style.display = saldoNuevo > 0.009 ? 'block' : 'none';
            fechaLimiteEdicion.required = saldoNuevo > 0.009;
            if (saldoNuevo <= 0.009) fechaLimiteEdicion.value = '';
            else if (!fechaLimiteEdicion.value) fechaLimiteEdicion.value = window._fechaLimitePagoOriginal || '';
            document.getElementById('devolucionEdicionContainer').style.display = devolucion > 0.009 ? 'block' : 'none';
            document.getElementById('devolucionEdicion').value = 'S/. ' + devolucion.toFixed(2);
            document.getElementById('avisoPagoEdicion').textContent = devolucion > 0.009
                ? 'El total nuevo es menor a lo pagado. Se devolverá la diferencia al guardar.'
                : 'Los pagos existentes se conservan; el estado y saldo se recalcularán al guardar.';
            document.getElementById('metodoVueltoContainer').style.display = devolucion > 0.009 ? 'block' : 'none';
        }

        function cambiarCantidadVentaEdicion(indice, valor) {
            const cantidad = Number(valor);
            if (!Number.isFinite(cantidad) || cantidad <= 0) {
                mostrarAlertaErrorTiempo('La cantidad debe ser mayor a cero');
                renderDetalleVentaEdicion();
                return;
            }
            const item = window._detalleVentaEditar[indice];
            item.cantidad = cantidad;
            if (item.aplicarDescuento) {
                const cantidadBase = cantidad / (Number(item.FactorAplicado) || 1);
                let descuento = 0;
                (item.descuentos || []).forEach(regla => {
                    if (cantidadBase >= Number(regla.CantidadMinima)) descuento = Number(regla.PorcentajeDescuento);
                });
                item.PorcentajeDescuento = descuento;
                item.PrecioConDescuento = Number((Number(item.precio_venta) * (1 - descuento / 100)).toFixed(2));
            }
            renderDetalleVentaEdicion();
        }

        function quitarProductoVentaEdicion(indice) {
            window._detalleVentaEditar.splice(indice, 1);
            renderDetalleVentaEdicion();
        }

        function añadirProductoAEdicion(idArticulo, precioVenta, stockVenta, unidad, factorAplicado, porcentajeDescuento, precioConDescuento, aplicarDescuento) {
            const id = Number(idArticulo);
            const cantidad = Number(stockVenta);
            const precio = Number(precioVenta);
            const factor = Number(factorAplicado) || 1;
            if (!id || cantidad <= 0 || precio <= 0) {
                mostrarAlertaErrorTiempo('Verifica la cantidad y el precio del artículo');
                return;
            }
            fetch('../operaciones/get_producto.php?id=' + encodeURIComponent(id))
                .then(response => response.json())
                .then(resp => {
                    if (!resp.resultado) throw new Error('No se pudo verificar el artículo');
                    const article = resp.datos;
                    const stockLiberado = window._stockOriginalVenta[id] || 0;
                    const stockEnDetalle = window._detalleVentaEditar
                        .filter(item => Number(item.Cod_Articulo) === id)
                        .reduce((total, item) => total + Number(item.cantidad) / (Number(item.FactorAplicado) || 1), 0);
                    if (Number(article.Cantidad) + stockLiberado < stockEnDetalle + cantidad / factor) throw new Error('Stock insuficiente para esta cantidad');
                    window._detalleVentaEditar.push({
                        Cod_Articulo: id,
                        nombreArticulo: article.Nombre,
                        cantidad: cantidad,
                        precio_venta: precio,
                        PorcentajeDescuento: Number(porcentajeDescuento) || 0,
                        PrecioConDescuento: Number(precioConDescuento) || precio,
                        aplicarDescuento: aplicarDescuento,
                        Unidad: unidad || article.Unidad_Base || 'unidad',
                        FactorAplicado: factor,
                        descuentos: resp.descuentos || []
                    });
                    renderDetalleVentaEdicion();
                    ocultarFormulario('añadirProducto');
                    mostrarAlertaExitoTiempo('Producto añadido a la venta');
                })
                .catch(error => mostrarAlertaErrorTiempo(error.message));
        }

        document.addEventListener('DOMContentLoaded', cargarVentaParaEditar);
    </script>
    <?php } ?>
    <?php include "../includes/footer_2.php"; ?>
    
</body>
</html>