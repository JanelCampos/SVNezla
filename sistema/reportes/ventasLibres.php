<?php
include "../../conexion.php";
session_start();
include "../includes/paginador.php";
require_once __DIR__ . "/../includes/analytics.php";

$filters = analyticsGetDateFilters($_GET);
$yearOptions = analyticsGetYearOptions();
$busqueda = isset($_GET['busqueda']) ? trim((string)$_GET['busqueda']) : '';
$medioPago = isset($_GET['medioPago']) ? trim((string)$_GET['medioPago']) : '';
$tipoIngreso = isset($_GET['tipoIngreso']) ? trim((string)$_GET['tipoIngreso']) : '';
if (!in_array($medioPago, ['', 'efectivo', 'tarjeta'], true)) {
    $medioPago = '';
}
if (!in_array($tipoIngreso, ['', 'personal', 'capital'], true)) {
    $tipoIngreso = '';
}

$where = " WHERE fechaVentaLibre BETWEEN ? AND ?";
$types = "ss";
$params = [$filters['start_date'], $filters['end_date']];

if ($busqueda !== '') {
    $where .= " AND descripcion LIKE ?";
    $types .= "s";
    $params[] = "%" . $busqueda . "%";
}
if ($medioPago !== '') {
    $where .= " AND metodoPago = ?";
    $types .= "s";
    $params[] = $medioPago;
}
if ($tipoIngreso !== '') {
    $where .= " AND tipoIngreso = ?";
    $types .= "s";
    $params[] = $tipoIngreso;
}

$countQuery = $conexionDB->prepare("SELECT COUNT(*) AS total FROM ventalibre" . $where);
if (!$countQuery) {
    http_response_code(500);
    exit("No se pudo preparar la consulta de ventas libres.");
}
analyticsBindParams($countQuery, $types, $params);
if (!$countQuery->execute()) {
    http_response_code(500);
    exit("No se pudieron consultar las ventas libres.");
}
$totalRecords = (int)$countQuery->get_result()->fetch_assoc()['total'];
$countQuery->close();

$resultsPerPage = 10;
$totalPages = max(1, (int)ceil($totalRecords / $resultsPerPage));
$currentPage = isset($_GET['page']) ? max(1, min((int)$_GET['page'], $totalPages)) : 1;
$startFrom = ($currentPage - 1) * $resultsPerPage;

$query = $conexionDB->prepare("
    SELECT idVentaLibre, montoVentaLibre, fechaVentaLibre, metodoPago, tipoIngreso, descripcion
    FROM ventalibre" . $where . "
    ORDER BY idVentaLibre DESC
    LIMIT ?, ?
");
if (!$query) {
    http_response_code(500);
    exit("No se pudo preparar el listado de ventas libres.");
}
$listTypes = $types . "ii";
$listParams = $params;
$listParams[] = $startFrom;
$listParams[] = $resultsPerPage;
analyticsBindParams($query, $listTypes, $listParams);
if (!$query->execute()) {
    http_response_code(500);
    exit("No se pudo cargar el listado de ventas libres.");
}
$result = $query->get_result();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <?php include "../includes/scripts_2.php"; ?>
    <?php include "../includes/title.php"; ?>
</head>
<body>
    <?php include "../includes/header_2.php"; ?>
    <section id="container">
        <div class="bg-white p-3 rounded shadow mb-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h1 class="mb-0">Listado de ventas libres</h1>
                <div class="d-flex flex-wrap gap-2">
                    <a href="../operaciones/ventaLibre.php" class="btn_new"><i class="fas fa-plus"></i> Registrar venta libre</a>
                    <a href="gastos.php" class="btn btn-outline-secondary">Gastos</a>
                </div>
            </div>
        </div>

        <form method="get" action="ventasLibres.php" class="header_container">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="busqueda">Descripción</label>
                    <input class="filtrosBusqueda" type="text" name="busqueda" id="busqueda" placeholder="Palabra clave" value="<?php echo htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="medioPago">Medio de pago</label>
                    <select class="filtrosBusqueda" name="medioPago" id="medioPago">
                        <option value="">Todos</option>
                        <option value="efectivo" <?php echo $medioPago === 'efectivo' ? 'selected' : ''; ?>>Efectivo</option>
                        <option value="tarjeta" <?php echo $medioPago === 'tarjeta' ? 'selected' : ''; ?>>Tarjeta</option>
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="tipoIngreso">Tipo de ingreso</label>
                    <select class="filtrosBusqueda" name="tipoIngreso" id="tipoIngreso">
                        <option value="">Todos</option>
                        <option value="personal" <?php echo $tipoIngreso === 'personal' ? 'selected' : ''; ?>>Personal</option>
                        <option value="capital" <?php echo $tipoIngreso === 'capital' ? 'selected' : ''; ?>>Capital</option>
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="period">Periodo</label>
                    <select class="filtrosBusqueda" name="period" id="period">
                        <option value="year" <?php echo $filters['period'] === 'year' ? 'selected' : ''; ?>>Anual</option>
                        <option value="month" <?php echo $filters['period'] === 'month' ? 'selected' : ''; ?>>Mensual</option>
                        <option value="custom" <?php echo $filters['period'] === 'custom' ? 'selected' : ''; ?>>Rango personalizado</option>
                    </select>
                </div>
                <div class="analytics-period-field col-12 col-md-4 col-lg-3" data-period-target="year">
                    <label for="year">Año</label>
                    <select class="filtrosBusqueda" name="year" id="year">
                        <?php foreach ($yearOptions as $yearOption) { ?>
                            <option value="<?php echo $yearOption; ?>" <?php echo (int)$filters['year'] === (int)$yearOption ? 'selected' : ''; ?>><?php echo $yearOption; ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="analytics-period-field col-12 col-md-4 col-lg-3" data-period-target="month">
                    <label for="month">Mes</label>
                    <input class="filtrosBusqueda" type="month" name="month" id="month" value="<?php echo htmlspecialchars($filters['month'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="analytics-period-field col-12 col-md-4 col-lg-3" data-period-target="custom">
                    <label for="start_date">Fecha inicio</label>
                    <input class="filtrosBusqueda" type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($filters['start_date'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="analytics-period-field col-12 col-md-4 col-lg-3" data-period-target="custom">
                    <label for="end_date">Fecha fin</label>
                    <input class="filtrosBusqueda" type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($filters['end_date'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Aplicar filtros</button>
                        <a href="ventasLibres.php" class="btn btn-outline-secondary">Restablecer</a>
                    </div>
                </div>
            </div>
        </form>

        <div class="containerTable">
            <table id="tablaVentasLibres">
                <thead>
                    <tr>
                        <th>Id</th>
                        <th>Descripción</th>
                        <th>Monto</th>
                        <th>Fecha</th>
                        <th>Medio de pago</th>
                        <th>Tipo de ingreso</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result->num_rows > 0) { ?>
                        <?php while ($data = $result->fetch_assoc()) { ?>
                            <tr>
                                <td><?php echo (int)$data['idVentaLibre']; ?></td>
                                <td><?php echo htmlspecialchars((string)$data['descripcion'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>S/. <?php echo number_format((float)$data['montoVentaLibre'], 2); ?></td>
                                <td><?php echo htmlspecialchars($data['fechaVentaLibre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($data['metodoPago'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($data['tipoIngreso'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <button class="btn btn-outline-danger btn-sm" type="button" onclick="prepararAnulacionVentaLibre(<?php echo (int)$data['idVentaLibre']; ?>)">Anular venta libre</button>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr><td colspan="7" class="text-center">No se encontraron ventas libres.</td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <?php renderPaginator($totalRecords, $resultsPerPage, $currentPage, 'ventasLibres.php'); ?>
        <?php $query->close(); ?>

        <div id="anularVentaLibre" class="modal fade" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Anular venta libre</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="idVentaLibreAnular">
                        <p class="bg-danger text-white p-2 mb-0">¿Está seguro de anular esta venta libre? Esta operación no se puede revertir.</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-primary" type="button" onclick="anularVentaLibre()">Confirmar</button>
                        <button class="btn btn-secondary" type="button" onclick="ocultarFormulario('anularVentaLibre')">Cancelar</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php include "../includes/footer_2.php"; ?>
    <script>
        (function () {
            const periodControl = document.getElementById('period');
            const fields = document.querySelectorAll('.analytics-period-field');

            function refreshPeriodFields() {
                fields.forEach(function (field) {
                    field.style.display = field.getAttribute('data-period-target') === periodControl.value ? '' : 'none';
                });
            }

            refreshPeriodFields();
            periodControl.addEventListener('change', refreshPeriodFields);
        })();

        function anularVentaLibre() {
            const idVentaLibre = document.getElementById('idVentaLibreAnular').value;
            fetch('anularVentaLibre.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({idVentaLibre: idVentaLibre})
            })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (data.resultado) {
                    ocultarFormulario('anularVentaLibre');
                    localStorage.setItem('showMessage', data.mensaje);
                    location.reload();
                } else {
                    mostrarAlertaErrorTiempo(data.mensaje);
                }
            })
            .catch(function () {
                mostrarAlertaErrorTiempo('No se pudo completar la anulación de la venta libre.');
            });
        }

        function prepararAnulacionVentaLibre(idVentaLibre) {
            document.getElementById('idVentaLibreAnular').value = idVentaLibre;
            mostrarFormulario('anularVentaLibre', idVentaLibre);
        }
    </script>
</body>
</html>
