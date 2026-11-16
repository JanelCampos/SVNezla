<?php
    session_start();
    include "../../conexion.php";
    date_default_timezone_set('America/Lima');

    if (empty($_SESSION['active'])) {
        header('location: ../');
        exit;
    }

    $idCotizacion = isset($_GET['idCotizacion']) ? intval($_GET['idCotizacion']) : 0;
    $nPdf = isset($_GET['nPdf']) ? intval($_GET['nPdf']) : 0;
    $nExcel = isset($_GET['nExcel']) ? intval($_GET['nExcel']) : 0;
    $nTicket = isset($_GET['nTicket']) ? intval($_GET['nTicket']) : 0;

    if ($idCotizacion <= 0) {
        die("Cotización no encontrada");
    }

    $cotizacion = null;
    $cliente = null;
    $empleado = null;
    $detalle = [];

    $tablaClientes = 'clientes';
    $colCliId = 'Id_Cliente';
    $colCliDni = 'Dni';
    $colCliRuc = 'ruc';
    $colCliNombre = 'Nombre';
    $colCliDir = 'direccion';
    $colCliTel = 'Telefono';

    $qCheck = $conexionDB->prepare("SELECT 1 FROM clientes LIMIT 1");
    if (!$qCheck) {
        $tablaClientes = 'cliente';
        $colCliId = 'IdCliente';
        $colCliDni = 'dniCliente';
        $colCliRuc = 'rucCliente';
        $colCliNombre = 'nombreCliente';
        $colCliDir = 'direccionCliente';
        $colCliTel = 'telefonoCliente';
    } else {
        $qCheck->close();
    }

    $sqlCot = "SELECT c.*, 
                    cl.$colCliDni AS DniCliente, cl.$colCliNombre AS NombreCliente, 
                    cl.$colCliDir AS DireccionCliente, cl.$colCliTel AS TelefonoCliente,
                    e.Nombre AS NombreEmpleado, cl.$colCliRuc AS RucCliente
               FROM cotizaciones c
               LEFT JOIN $tablaClientes cl ON c.Cod_Cliente = cl.$colCliId
               LEFT JOIN empleados e ON c.Cod_Empleado = e.IdEmpleado
               WHERE c.IdCotizacion = ? LIMIT 1";
    $queryCot = $conexionDB->prepare($sqlCot);
    if ($queryCot) {
        $queryCot->bind_param("i", $idCotizacion);
        if ($queryCot->execute()) {
            $res = $queryCot->get_result();
            if ($res->num_rows > 0) {
                $cotizacion = $res->fetch_assoc();
            }
        }
        $queryCot->close();
    }

    if (!$cotizacion) {
        die("Cotización no encontrada");
    }

    $sqlDet = "SELECT dc.*, COALESCE(a.codigoBarras, '') AS codigoBarras, COALESCE(a.Marca, '') AS marca  
               FROM detalle_cotizacion dc 
               LEFT JOIN articulos a ON a.IdArticulo = dc.Cod_Articulo 
               WHERE dc.Cod_Cotizacion = ? 
               ORDER BY dc.IdDetalle ASC";
    $queryDet = $conexionDB->prepare($sqlDet);
    if ($queryDet) {
        $queryDet->bind_param("i", $idCotizacion);
        if ($queryDet->execute()) {
            $resDet = $queryDet->get_result();
            while ($row = $resDet->fetch_assoc()) {
                $detalle[] = $row;
            }
        }
        $queryDet->close();
    }

    if ($nExcel == 1) {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename=cotizacion_' . str_pad($idCotizacion, 4, '0', STR_PAD_LEFT) . '.xls');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
        <head>
            <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        </head>
        <body>';

        echo '<table border="1" cellpadding="3" cellspacing="0">';
        echo '<tr><td colspan="6" align="center" style="font-size:16pt;font-weight:bold;">' . 'NEZLA AUTOPARTES' . '</td></tr>';
        echo '<tr><td colspan="6" align="center">' . 'Jr. Beato Masias 219, Cajamarca, Peru | R.U.C. N° 20614841081 | Tel: 921539340' . '</td></tr>';
        echo '<tr><td colspan="6" align="center" style="font-size:14pt;font-weight:bold;">' . 'COTIZACIÓN N° ' . str_pad($idCotizacion, 4, '0', STR_PAD_LEFT) . '</td></tr>';
        echo '<tr><td colspan="6">&nbsp;</td></tr>';

        echo '<tr><td colspan="3"><strong>Fecha emisión:</strong></td><td colspan="3">' . date('d/m/Y H:i', strtotime($cotizacion['Fecha'])) . '</td></tr>';
        echo '<tr><td colspan="3"><strong>Cliente:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['NombreCliente']) . '</td></tr>';
        echo '<tr><td colspan="3"><strong>DNI:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['DniCliente']) . '</td></tr>';
        echo '<tr><td colspan="3"><strong>RUC:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['RucCliente']) . '</td></tr>';
        echo '<tr><td colspan="3"><strong>Dirección:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['DireccionCliente']) . '</td></tr>';
        echo '<tr><td colspan="3"><strong>Teléfono:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['TelefonoCliente']) . '</td></tr>';
        if (!empty($cotizacion['VigenciaHasta'])) {
            echo '<tr><td colspan="3"><strong>Vigencia hasta:</strong></td><td colspan="3">' . date('d/m/Y', strtotime($cotizacion['VigenciaHasta'])) . '</td></tr>';
        }
        echo '<tr><td colspan="3"><strong>Vendedor:</strong></td><td colspan="3">' . htmlspecialchars($cotizacion['NombreEmpleado']) . '</td></tr>';
        echo '<tr><td colspan="6">&nbsp;</td></tr>';

        echo '<tr style="background-color:#f0f0f0;font-weight:bold;">
                <th>Item</th>
                <th>Código</th>
                <th>Descripción</th>
                <th>Marca</th>
                <th>Cantidad</th>
                <th>Precio</th>
                <th>Total</th>
              </tr>';

        $item = 1;
        $total = 0;
        foreach ($detalle as $d) {
            $cant = floatval($d['Cantidad']);
            $pUnit = floatval($d['PrecioUnitario']);
            $pCDes = floatval($d['PrecioConDescuento']);
            $precio = ($pCDes > 0) ? $pCDes : $pUnit;
            $sub = floatval($d['SubTotal']);
            $total += $sub;
            $codigo = !empty($d['codigoBarras']) ? $d['codigoBarras'] : '-';
            $unidad = (!empty($d['Unidad']) && $d['Unidad'] !== '-') ? ' ' . $d['Unidad'] : '';

            echo '<tr>';
            echo '<td align="center">' . $item . '</td>';
            echo '<td align="center">' . htmlspecialchars($codigo) . '</td>';
            echo '<td>' . htmlspecialchars($d['NombreArticulo']) . '</td>';
            echo '<td>' . htmlspecialchars($d['marca']) . '</td>';
            echo '<td align="center">' . number_format($cant, 2) . htmlspecialchars($unidad) . '</td>';
            echo '<td align="right">S/. ' . number_format($precio, 2) . '</td>';
            echo '<td align="right">S/. ' . number_format($sub, 2) . '</td>';
            echo '</tr>';
            $item++;
        }

        echo '<tr><td colspan="5" align="right" style="font-weight:bold;">SubTotal:</td><td align="right" style="font-weight:bold;">S/. ' . number_format(floatval($cotizacion['SubTotal']), 2) . '</td></tr>';
        echo '<tr><td colspan="5" align="right" style="font-weight:bold;font-size:12pt;">Total:</td><td align="right" style="font-weight:bold;font-size:12pt;">S/. ' . number_format(floatval($cotizacion['Total']), 2) . '</td></tr>';

        if (!empty($cotizacion['Observaciones'])) {
            echo '<tr><td colspan="6">&nbsp;</td></tr>';
            echo '<tr><td colspan="6"><strong>Observaciones:</strong><br>' . nl2br(htmlspecialchars($cotizacion['Observaciones'])) . '</td></tr>';
        }

        echo '</table>';
        echo '</body></html>';
        exit;
    }

    if ($nPdf == 1) {
        $fpdfPath = '../../fpdf/fpdf.php';
        if (!file_exists($fpdfPath)) {
            $fpdfPath = '../fpdf.php';
        }
        if (!file_exists($fpdfPath)) {
            die("Librería FPDF no encontrada en: " . $fpdfPath);
        }
        require $fpdfPath;

        class PDF extends FPDF
        {
            function Header()
            {   
                $this->Image('../../img/logo_ferreteria.png',10,10,20);
                $this->SetFont('Arial', 'B', 16);
                $this->Cell(0, 10, utf8_decode('NEZLA AUTOPARTES'), 0, 1, 'C');
                $this->SetFont('Arial', '', 9);
                $this->Cell(0, 5, utf8_decode('Jr. Beato Masias 219, Cajamarca, Peru'), 0, 1, 'C');
                $this->Cell(0, 5, utf8_decode('R.U.C. N° 20614841081'), 0, 1, 'C');
                $this->Cell(0, 5, 'Tel: 921539340', 0, 1, 'C');
                $this->SetDrawColor(0, 0, 0);
                $this->Line(10, $this->GetY() + 2, $this->GetPageWidth() - 10, $this->GetY() + 2);
                $this->Ln(6);
            }

            function Footer()
            {
                $this->SetY(-15);
                $this->SetFont('Arial', 'I', 8);
                $this->Cell(0, 10, utf8_decode('Página ') . $this->PageNo() . '/{nb}', 0, 0, 'C');
                $this->Ln(4);
                $this->Cell(0, 10, 'Generado: ' . date('d/m/Y H:i:s'), 0, 0, 'R');
            }

            function TableHeader($headers, $widths, $aligns)
            {
                $this->SetFont('Arial', 'B', 9);
                $this->SetFillColor(220, 220, 220);
                for ($i = 0; $i < count($headers); $i++) {
                    $this->Cell($widths[$i], 7, utf8_decode($headers[$i]), 1, 0, $aligns[$i], true);
                }
                $this->Ln();
            }

            function TableRow($data, $widths, $aligns, $fill = false)
            {
                $this->SetFont('Arial', '', 9);
                if ($fill) $this->SetFillColor(245, 245, 245);
                else $this->SetFillColor(255, 255, 255);
                for ($i = 0; $i < count($data); $i++) {
                    $this->Cell($widths[$i], 6, utf8_decode($data[$i]), 1, 0, $aligns[$i], true);
                }
                $this->Ln();
            }
        }

        $pdf = new PDF('L', 'mm', 'A4');
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetMargins(10, 10, 10);

        $pdf->SetFont('Arial', 'B', 14);
        $pdf->SetFillColor(0, 51, 102);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(0, 10, utf8_decode('COTIZACION N° ' . str_pad($idCotizacion, 4, '0', STR_PAD_LEFT)), 1, 1, 'C', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(3);

        $pdf->SetFont('Arial', '', 9);
        $wColLbl = 30;
        $wColVal = 65;
        $y0 = $pdf->GetY();

        $pdf->Cell($wColLbl, 6, 'Fecha emision:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, date('d/m/Y H:i', strtotime($cotizacion['Fecha'])), 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, 'Cliente:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, utf8_decode($cotizacion['NombreCliente']), 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, 'DNI:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, $cotizacion['DniCliente'], 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, 'RUC:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, $cotizacion['RucCliente'], 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, utf8_decode('Dirección:'), 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, utf8_decode($cotizacion['DireccionCliente']), 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, utf8_decode('Teléfono:'), 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, $cotizacion['TelefonoCliente'], 0, 1);
        $pdf->SetFont('Arial', '', 9);

        $xRight = 140;
        $y1 = $pdf->GetY();
        $pdf->SetXY($xRight, $y0);

        $pdf->Cell($wColLbl, 6, 'Vigencia hasta:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, !empty($cotizacion['VigenciaHasta']) ? date('d/m/Y', strtotime($cotizacion['VigenciaHasta'])) : '-', 0, 1);
        $pdf->SetX($xRight);
        $pdf->SetFont('Arial', '', 9);

        $pdf->Cell($wColLbl, 6, 'Vendedor:', 0, 0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell($wColVal, 6, utf8_decode($cotizacion['NombreEmpleado']), 0, 1);

        if ($pdf->GetY() < $y1) $pdf->SetY($y1);
        $pdf->Ln(4);

        $headers = ['Item', 'Código', 'Descripción', 'Marca', 'Cantidad', 'Precio', 'Total'];
        $widths = [15, 45, 117, 20, 25, 25, 30];
        $aligns = ['C', 'C', 'L', 'C', 'C', 'R', 'R'];
        $pdf->TableHeader($headers, $widths, $aligns);

        $item = 1;
        $fill = false;
        foreach ($detalle as $d) {
            $cant = floatval($d['Cantidad']);
            $pUnit = floatval($d['PrecioUnitario']);
            $pCDes = floatval($d['PrecioConDescuento']);
            $precio = ($pCDes > 0) ? $pCDes : $pUnit;
            $sub = floatval($d['SubTotal']);
            $codigo = !empty($d['codigoBarras']) ? $d['codigoBarras'] : '-';
            $unidad = (!empty($d['Unidad']) && $d['Unidad'] !== '-') ? ' ' . $d['Unidad'] : '';

            $pdf->TableRow([
                $item,
                $codigo,
                $d['NombreArticulo'],
                $d['marca'],
                number_format($cant, 2) . $unidad,
                'S/. ' . number_format($precio, 2),
                'S/. ' . number_format($sub, 2)
            ], $widths, $aligns, $fill);
            $fill = !$fill;
            $item++;
        }

        $pdf->Ln(2);
        $wTotalLabel = $widths[0] + $widths[1] + $widths[2] + $widths[3] + $widths[4];
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell($wTotalLabel, 7, 'SUBTOTAL:', 1, 0, 'R');
        $pdf->Cell($widths[5], 7, 'S/. ' . number_format(floatval($cotizacion['SubTotal']), 2), 1, 1, 'R');

        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetFillColor(0, 51, 102);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell($wTotalLabel, 8, 'TOTAL:', 1, 0, 'R', true);
        $pdf->Cell($widths[5], 8, 'S/. ' . number_format(floatval($cotizacion['Total']), 2), 1, 1, 'R', true);
        $pdf->SetTextColor(0, 0, 0);

        if (!empty($cotizacion['Observaciones'])) {
            $pdf->Ln(5);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(0, 7, 'OBSERVACIONES:', 0, 1);
            $pdf->SetFont('Arial', '', 9);
            $pdf->MultiCell(0, 5, utf8_decode($cotizacion['Observaciones']), 1);
        }

        $pdf->Ln(10);
        $pdf->SetFont('Arial', 'I', 8);
        $pdf->Cell(0, 5, utf8_decode('Documento generado por sistema SVPachacutec - Válido con firma del autorizado'), 0, 1, 'C');

        $pdf->Output('I', 'cotizacion_' . str_pad($idCotizacion, 4, '0', STR_PAD_LEFT) . '.pdf');
        exit;
    }

    if ($nTicket == 1) {
        $fpdfPath = '../../fpdf/fpdf.php';

        if (!file_exists($fpdfPath)) {
            $fpdfPath = '../fpdf.php';
        }

        if (!file_exists($fpdfPath)) {
            die("Librería FPDF no encontrada en: " . $fpdfPath);
        }

        require $fpdfPath;

        class PDFTicket extends FPDF
        {
            function Header()
            {
                $this->Image('../../img/logo_ferreteria.png',7,5,15);
                $this->SetFont('Arial', 'B', 14);
                $this->Cell(0, 7, utf8_decode('NEZLA AUTOPARTES'), 0, 1, 'C');

                $this->SetFont('Arial', '', 8);
                $this->Cell(0, 4, utf8_decode('Jr. Beato Masias 219, Cajamarca, Peru'), 0, 1, 'C');
                $this->Cell(0, 4, utf8_decode('R.U.C. N° 20614841081'), 0, 1, 'C');
                $this->Cell(0, 4, 'Tel: 921539340', 0, 1, 'C');

                $this->Ln(2);

                $this->Line(
                    5,
                    $this->GetY(),
                    $this->GetPageWidth() - 5,
                    $this->GetY()
                );

                $this->Ln(3);
            }

            function Footer()
            {
                $this->SetY(-10);
                $this->SetFont('Arial', '', 7);

                $this->Cell(
                    0,
                    4,
                    utf8_decode('Generado: ') . date('d/m/Y H:i:s'),
                    0,
                    0,
                    'C'
                );
            }

            function TableHeader()
            {
                $this->SetFont('Arial', 'B', 8);
                $this->SetFillColor(230, 230, 230);

                // Cantidad
                $this->Cell(15, 6, 'CANT.', 1, 0, 'C', true);

                // Producto
                $this->Cell(40, 6, utf8_decode('ARTÍCULO'), 1, 0, 'L', true);

                // Precio
                $this->Cell(13, 6, 'P.UNIT.', 1, 0, 'R', true);

                // Descuento
                $this->Cell(10, 6, 'DSCT.', 1, 0, 'R', true);

                //precio con descuento
                $this->Cell(13, 6, 'P.C/Des', 1, 0, 'R', true);

                // Subtotal
                $this->Cell(16, 6, 'TOTAL', 1, 1, 'R', true);
            }

            function TableRow($data, $fill = false)
            {
                $this->SetFont('Arial', '', 7.5);

                if ($fill) {
                    $this->SetFillColor(248, 248, 248);
                } else {
                    $this->SetFillColor(255, 255, 255);
                }

                $this->Cell(15, 6, $data[1] . ' ' . $data[2], 1, 0, 'C', true);
                $this->Cell(40, 6, utf8_decode($data[0]), 1, 0, 'L', true);
                $this->Cell(13, 6, $data[3], 1, 0, 'R', true);
                $this->Cell(10, 6, $data[4], 1, 0, 'R', true);
                $this->Cell(13, 6, $data[5], 1, 0, 'R', true);
                $this->Cell(16, 6, $data[6], 1, 1, 'R', true);
            }
        }

        // =========================================================
        // CREAR TICKET
        // =========================================================

        $pdf = new PDFTicket('P', 'mm', [117, 200]);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 12);

        $pdf->AddPage();

        // =========================================================
        // NÚMERO DE COTIZACIÓN
        // =========================================================

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->SetFillColor(0, 51, 102);
        $pdf->SetTextColor(255, 255, 255);

        $pdf->Cell(
            0,
            7,
            utf8_decode(
                'COTIZACIÓN N° ' .
                str_pad($idCotizacion, 4, '0', STR_PAD_LEFT)
            ),
            1,
            1,
            'C',
            true
        );

        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(3);

        // =========================================================
        // DATOS DEL CLIENTE
        // =========================================================

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'Fecha:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            date('d/m/Y H:i', strtotime($cotizacion['Fecha'])),
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'Cliente:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            utf8_decode($cotizacion['NombreCliente']),
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'DNI:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            $cotizacion['DniCliente'],
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'RUC:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            $cotizacion['RucCliente'],
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, utf8_decode('Teléfono:'), 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            $cotizacion['TelefonoCliente'],
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'Vigencia:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            !empty($cotizacion['VigenciaHasta'])
                ? date('d/m/Y', strtotime($cotizacion['VigenciaHasta']))
                : '-',
            0,
            1
        );

        $pdf->SetFont('Arial', '', 8);

        $pdf->Cell(25, 5, 'Vendedor:', 0, 0);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(
            0,
            5,
            utf8_decode($cotizacion['NombreEmpleado']),
            0,
            1
        );

        $pdf->Ln(3);

        // =========================================================
        // DETALLE
        // =========================================================

        $pdf->TableHeader();

        $fill = false;

        foreach ($detalle as $d) {

            $cant = floatval($d['Cantidad']);
            $pUnit = floatval($d['PrecioUnitario']);
            $pDto = floatval($d['PorcentajeDescuento']);
            $pCDes = floatval($d['PrecioConDescuento']);
            $sub = floatval($d['SubTotal']);

            $pdf->TableRow([
                $d['NombreArticulo'],
                number_format($cant, 2),
                $d['Unidad'],
                'S/. ' . number_format($pUnit, 2),
                number_format($pDto, 1) . '%',
                'S/. ' . number_format($pCDes, 2), 
                'S/. ' . number_format($sub, 2)
            ], $fill);

            $fill = !$fill;
        }

        // =========================================================
        // TOTALES
        // =========================================================

        $pdf->Ln(3);

        $pdf->SetFont('Arial', 'B', 9);

        $pdf->Cell(90, 6, 'SUBTOTAL:', 1, 0, 'R');
        $pdf->Cell(
            17,
            6,
            'S/. ' . number_format(floatval($cotizacion['SubTotal']), 2),
            1,
            1,
            'R'
        );

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->SetFillColor(0, 51, 102);
        $pdf->SetTextColor(255, 255, 255);

        $pdf->Cell(90, 8, 'TOTAL: ', 1, 0, 'R', true);

        $pdf->Cell(
            17,
            8,
            'S/. ' . number_format(floatval($cotizacion['Total']), 2),
            1,
            1,
            'R',
            true
        );

        $pdf->SetTextColor(0, 0, 0);

        // =========================================================
        // OBSERVACIONES
        // =========================================================

        if (!empty($cotizacion['Observaciones'])) {

            $pdf->Ln(4);

            $pdf->SetFont('Arial', 'B', 8);
            $pdf->Cell(0, 5, 'OBSERVACIONES:', 0, 1);

            $pdf->SetFont('Arial', '', 7.5);

            $pdf->MultiCell(
                0,
                4,
                utf8_decode($cotizacion['Observaciones']),
                1
            );
        }

        // =========================================================
        // PIE
        // =========================================================

        $pdf->Ln(5);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->MultiCell(
            0,
            4,
            utf8_decode(
                'Documento generado por sistema SVPachacutec'
            ),
            0,
            'C'
        );

        $pdf->Output(
            'I',
            'cotizacion_' .
            str_pad($idCotizacion, 4, '0', STR_PAD_LEFT) .
            '.pdf'
        );

        exit;
    }

    die("Cotización no encontrada");
?>
