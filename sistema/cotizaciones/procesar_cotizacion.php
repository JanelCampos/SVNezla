<?php
    session_start();
    include "../../conexion.php";
    header('Content-Type: application/json');
    include "../includes/zona_horaria.php";

    if (empty($_SESSION['active']) || ($_SESSION['rol'] != 1 && $_SESSION['rol'] != 2)) {
        echo json_encode(['resultado' => false, 'mensaje' => 'Acceso no autorizado']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $codEmpleado = $_SESSION['idUser'];
    $idCotizacionEditar = isset($input['IdCotizacion']) ? intval($input['IdCotizacion']) : 0;

    if ($idCotizacionEditar > 0 && !$conexionDB->begin_transaction()) {
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo iniciar la edición']);
        exit;
    }

    $dniCliente = isset($input['dniCliente']) ? trim($input['dniCliente']) : '';
    $rucCliente = isset($input['rucCliente']) ? trim($input['rucCliente']) : '';
    $nombreCliente = isset($input['nombreCliente']) ? trim($input['nombreCliente']) : '';
    $direccionCliente = isset($input['direccionCliente']) ? trim($input['direccionCliente']) : '';
    $telefonoCliente = isset($input['telefonoCliente']) ? trim($input['telefonoCliente']) : '';
    $fechaVigencia = isset($input['fechaVigencia']) ? trim($input['fechaVigencia']) : date('Y-m-d', strtotime('+7 days'));
    $observaciones = isset($input['observaciones']) ? trim($input['observaciones']) : '';

    if (empty($dniCliente) || empty($nombreCliente)) {
        echo json_encode(['resultado' => false, 'mensaje' => 'DNI y nombre del cliente son obligatorios']);
        exit;
    }

    $idCliente = null;

    $queryBuscarCliente = null;
    $tablaClientes = 'clientes';
    $colDni = 'Dni';
    $colRuc = 'ruc';
    $colNombre = 'Nombre';
    $colDireccion = 'direccion';
    $colTelefono = 'Telefono';
    $colId = 'Id_Cliente';
    $colFecha = 'Fecha_Registro';

    $queryCheck = $conexionDB->prepare("SELECT 1 FROM clientes LIMIT 1");
    if (!$queryCheck) {
        $tablaClientes = 'cliente';
        $colDni = 'dniCliente';
        $colRuc = 'dniRuc';
        $colNombre = 'nombreCliente';
        $colDireccion = 'direccionCliente';
        $colTelefono = 'telefonoCliente';
        $colId = 'IdCliente';
        $colFecha = 'fechaRegistroCliente';
    } else {
        $queryCheck->close();
    }

    $sqlBuscar = "SELECT $colId FROM $tablaClientes WHERE $colDni = ? LIMIT 1";
    $queryBuscarCliente = $conexionDB->prepare($sqlBuscar);
    if ($queryBuscarCliente) {
        $queryBuscarCliente->bind_param("s", $dniCliente);
        if ($queryBuscarCliente->execute()) {
            $res = $queryBuscarCliente->get_result();
            if ($res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $idCliente = intval($row[$colId]);
            }
        }
        $queryBuscarCliente->close();
    }

    if ($idCliente === null) {
        $fechaReg = date('Y-m-d');
        $sqlInsert = "INSERT INTO $tablaClientes ($colDni, $colRuc, $colNombre, $colDireccion, $colTelefono, $colFecha) VALUES (?, ?, ?, ?, ?, ?)";
        $queryInsertCliente = $conexionDB->prepare($sqlInsert);
        if ($queryInsertCliente) {
            $queryInsertCliente->bind_param("ssssss", $dniCliente, $rucCliente, $nombreCliente, $direccionCliente, $telefonoCliente, $fechaReg);
            if ($queryInsertCliente->execute()) {
                $idCliente = $queryInsertCliente->insert_id;
            }
            $queryInsertCliente->close();
        }

        if ($idCliente === null) {
            $sqlInsertFallback = "INSERT INTO $tablaClientes ($colDni, $colRuc, $colNombre, $colDireccion, $colTelefono) VALUES (?, ?, ?, ?, ?)";
            $queryInsertFb = $conexionDB->prepare($sqlInsertFallback);
            if ($queryInsertFb) {
                $queryInsertFb->bind_param("sssss", $dniCliente, $rucCliente, $nombreCliente, $direccionCliente, $telefonoCliente);
                if ($queryInsertFb->execute()) {
                    $idCliente = $queryInsertFb->insert_id;
                }
                $queryInsertFb->close();
            }
        }
    }

    if ($idCliente === null) {
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo registrar o encontrar el cliente']);
        exit;
    }

    $detalle = [];
    $tablaTempExiste = false;
    $sqlCheckTemp = "SELECT 1 FROM detalle_cotizacion_temp LIMIT 1";
    $queryCheckTemp = $conexionDB->prepare($sqlCheckTemp);
    if ($queryCheckTemp) {
        if ($queryCheckTemp->execute()) {
            $queryCheckTemp->store_result();
            if ($queryCheckTemp->num_rows !== null) {
                $tablaTempExiste = true;
            }
        }
        $queryCheckTemp->close();
    }

    if ($tablaTempExiste && $idCotizacionEditar <= 0) {
        $sqlTemp = "SELECT * FROM detalle_cotizacion_temp WHERE Cod_Empleado = ?";
        $queryTemp = $conexionDB->prepare($sqlTemp);
        if ($queryTemp) {
            $queryTemp->bind_param("i", $codEmpleado);
            if ($queryTemp->execute()) {
                $resTemp = $queryTemp->get_result();
                if ($resTemp->num_rows > 0) {
                    while ($row = $resTemp->fetch_assoc()) {
                        $detalle[] = $row;
                    }
                }
            }
            $queryTemp->close();
        }
    }

    if (count($detalle) === 0 && isset($input['detalle']) && is_array($input['detalle'])) {
        $detalle = $input['detalle'];
    }

    if (count($detalle) === 0) {
        echo json_encode(['resultado' => false, 'mensaje' => 'Sin artículos']);
        exit;
    }

    $subTotal = 0;
    foreach ($detalle as $item) {
        $precioConDto = floatval(isset($item['PrecioConDescuento']) && $item['PrecioConDescuento'] > 0 ? $item['PrecioConDescuento'] : (isset($item['precio_venta']) ? $item['precio_venta'] : 0));
        $cantidad = floatval(isset($item['cantidad']) ? $item['cantidad'] : (isset($item['Cantidad']) ? $item['Cantidad'] : 0));
        $codArticulo = intval(isset($item['codArticulo']) ? $item['codArticulo'] : (isset($item['Cod_Articulo']) ? $item['Cod_Articulo'] : (isset($item['IdArticulo']) ? $item['IdArticulo'] : 0)));
        $factorAplicado = floatval(isset($item['FactorAplicado']) ? $item['FactorAplicado'] : 1);
        $porcentajeDto = floatval(isset($item['PorcentajeDescuento']) ? $item['PorcentajeDescuento'] : 0);
        if ($codArticulo <= 0 || $cantidad <= 0 || $precioConDto <= 0 || $factorAplicado <= 0 || $porcentajeDto < 0 || $porcentajeDto > 100) {
            if ($idCotizacionEditar > 0) $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'El detalle contiene productos, cantidades o precios inválidos']);
            exit;
        }
        $subTotal += $precioConDto * $cantidad;
    }
    $total = $subTotal;

    $idCotizacion = $idCotizacionEditar;
    $estado = $fechaVigencia >= date('Y-m-d') ? 'vigente' : 'vencida';
    if ($idCotizacionEditar > 0) {
        $queryEstado = $conexionDB->prepare("SELECT Estado FROM cotizaciones WHERE IdCotizacion = ? FOR UPDATE");
        if (!$queryEstado) {
            $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo validar la cotización']);
            exit;
        }
        $queryEstado->bind_param("i", $idCotizacionEditar);
        $queryEstado->execute();
        $estadoActual = $queryEstado->get_result()->fetch_assoc();
        $queryEstado->close();
        if (!$estadoActual || in_array($estadoActual['Estado'], ['aprobada', 'anulada'], true)) {
            $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'Solo se pueden editar cotizaciones no aprobadas ni anuladas']);
            exit;
        }
        $queryUpdateCot = $conexionDB->prepare("UPDATE cotizaciones SET Cod_Cliente = ?, SubTotal = ?, Total = ?, Estado = ?, VigenciaHasta = ?, Observaciones = ? WHERE IdCotizacion = ?");
        if (!$queryUpdateCot) {
            $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo preparar la actualización']);
            exit;
        }
        $queryUpdateCot->bind_param("iddsssi", $idCliente, $subTotal, $total, $estado, $fechaVigencia, $observaciones, $idCotizacionEditar);
        $actualizada = $queryUpdateCot->execute();
        $queryUpdateCot->close();
        if (!$actualizada) {
            $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo actualizar la cotización']);
            exit;
        }
        $queryDeleteDetalle = $conexionDB->prepare("DELETE FROM detalle_cotizacion WHERE Cod_Cotizacion = ?");
        $queryDeleteDetalle->bind_param("i", $idCotizacionEditar);
        if (!$queryDeleteDetalle->execute()) {
            $queryDeleteDetalle->close();
            $conexionDB->rollback();
            echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo reemplazar el detalle']);
            exit;
        }
        $queryDeleteDetalle->close();
    } else {
        $fechaActual = date('Y-m-d H:i:s');
        $sqlInsertCot = "INSERT INTO cotizaciones (Fecha, Cod_Cliente, Cod_Empleado, SubTotal, Total, Estado, VigenciaHasta, Observaciones) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $queryInsertCot = $conexionDB->prepare($sqlInsertCot);
        if ($queryInsertCot) {
            $queryInsertCot->bind_param("siiddsss", $fechaActual, $idCliente, $codEmpleado, $subTotal, $total, $estado, $fechaVigencia, $observaciones);
            if ($queryInsertCot->execute()) {
                $idCotizacion = $queryInsertCot->insert_id;
            }
            $queryInsertCot->close();
        }
    }

    if ($idCotizacion === null) {
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo registrar la cotización']);
        exit;
    }

    $sqlInsertDet = "INSERT INTO detalle_cotizacion (Cod_Cotizacion, Cod_Articulo, NombreArticulo, Cantidad, PrecioUnitario, PorcentajeDescuento, PrecioConDescuento, SubTotal, Unidad, FactorAplicado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $queryInsertDet = $conexionDB->prepare($sqlInsertDet);
    if (!$queryInsertDet) {
        if ($idCotizacionEditar > 0) $conexionDB->rollback();
        else $conexionDB->query("DELETE FROM cotizaciones WHERE IdCotizacion = " . intval($idCotizacion));
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo preparar el detalle de la cotización']);
        exit;
    }
    if ($queryInsertDet) {
        foreach ($detalle as $item) {
            $codArticulo = intval(isset($item['codArticulo']) ? $item['codArticulo'] : (isset($item['Cod_Articulo']) ? $item['Cod_Articulo'] : (isset($item['IdArticulo']) ? $item['IdArticulo'] : 0)));
            $nombreArt = isset($item['nombreArticulo']) ? $item['nombreArticulo'] : (isset($item['NombreArticulo']) ? $item['NombreArticulo'] : '');
            $cantidad = floatval(isset($item['cantidad']) ? $item['cantidad'] : (isset($item['Cantidad']) ? $item['Cantidad'] : 0));
            $precioUnitario = floatval(isset($item['precio_venta']) ? $item['precio_venta'] : (isset($item['PrecioUnitario']) ? $item['PrecioUnitario'] : 0));
            $porcentajeDto = floatval(isset($item['PorcentajeDescuento']) ? $item['PorcentajeDescuento'] : 0);
            $precioConDto = floatval(isset($item['PrecioConDescuento']) && $item['PrecioConDescuento'] > 0 ? $item['PrecioConDescuento'] : $precioUnitario);
            $subTotalDet = $precioConDto * $cantidad;
            $unidad = isset($item['Unidad']) ? $item['Unidad'] : (isset($item['unidad']) ? $item['unidad'] : '-');
            $factorAplicado = floatval(isset($item['FactorAplicado']) ? $item['FactorAplicado'] : 1);

            $queryInsertDet->bind_param("iisdddddsd", $idCotizacion, $codArticulo, $nombreArt, $cantidad, $precioUnitario, $porcentajeDto, $precioConDto, $subTotalDet, $unidad, $factorAplicado);
            if (!$queryInsertDet->execute()) {
                $queryInsertDet->close();
                if ($idCotizacionEditar > 0) $conexionDB->rollback();
                else $conexionDB->query("DELETE FROM cotizaciones WHERE IdCotizacion = " . intval($idCotizacion));
                echo json_encode(['resultado' => false, 'mensaje' => 'No se pudo guardar el detalle de la cotización']);
                exit;
            }
        }
        $queryInsertDet->close();
    }

    if ($idCotizacionEditar > 0 && !$conexionDB->commit()) {
        $conexionDB->rollback();
        echo json_encode(['resultado' => false, 'mensaje' => 'No se pudieron confirmar los cambios']);
        exit;
    }

    if ($tablaTempExiste && $idCotizacionEditar <= 0) {
        $sqlLimpiarTemp = "DELETE FROM detalle_cotizacion_temp WHERE Cod_Empleado = ?";
        $queryLimpiarTemp = $conexionDB->prepare($sqlLimpiarTemp);
        if ($queryLimpiarTemp) {
            $queryLimpiarTemp->bind_param("i", $codEmpleado);
            $queryLimpiarTemp->execute();
            $queryLimpiarTemp->close();
        }
    }

    echo json_encode([
        'resultado' => true,
        'idCotizacion' => $idCotizacion,
        'mensaje' => $idCotizacionEditar > 0 ? 'Cotización actualizada' : 'Cotización guardada'
    ]);
?>
