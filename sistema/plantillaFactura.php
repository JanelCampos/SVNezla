<?php

require("../../fpdf/fpdf.php");

class facturaPDF extends FPDF
{
    // ============================================================
    // COLORES DEL DISEÑO
    // ============================================================

    private $azul = array(31, 92, 132);
    private $azulOscuro = array(11, 57, 84);
    private $grisClaro = array(235, 238, 240);
    private $grisLinea = array(205, 210, 214);
    private $grisTexto = array(80, 80, 80);


    // ============================================================
    // DATOS DE LA EMPRESA
    // ============================================================

    private $empresaNombre = 'NEZLA AUTOPARTES';

    // Reemplazar cuando tengas el RUC real
    private $empresaRuc = 'R.U.C. N° 20614841081';

    private $empresaDescripcion = 'Venta de Repuestos Multimarca';

    private $empresaDireccion =
        'Jr. Beato Masias 219, Cajamarca, Peru';

    private $empresaTelefono =
        'Cel: 921539340';

    // Reemplazar cuando tengas el correo real
    private $empresaEmail =
        'Email: nezlaperu@gmail.com';


    // ============================================================
    // DATOS DE LA VENTA
    // ============================================================

    private $nFactura = '';
    private $fechav = '';
    private $horav = '';

    private $nombresoc = '';
    private $nombreven = '';

    private $dnisoc = '';
    private $rucsoc = '';
    private $telefonoCliente = '';
    private $direccionCliente = '';


    // ============================================================
    // CONSTRUCTOR
    // ============================================================

    function __construct()
    {
        parent::__construct('P', 'mm', 'A4');

        $this->SetMargins(10, 10, 10);

        $this->SetAutoPageBreak(true, 20);

        $this->SetTitle('Nota de venta');
    }


    // ============================================================
    // ENCABEZADO
    // ============================================================

    function Header()
    {
        require("../../conexion.php");

        $dniCliente = isset($_REQUEST['cl'])
            ? (int)$_REQUEST['cl']
            : 0;

        $noFactura = isset($_REQUEST['f'])
            ? (int)$_REQUEST['f']
            : 0;


        // ========================================================
        // OBTENER INFORMACIÓN DE LA VENTA
        // ========================================================

        $sql = "
            SELECT
                v.IdVenta,

                DATE_FORMAT(v.Fecha, '%d/%m/%Y') AS fecha,

                DATE_FORMAT(v.Fecha, '%H:%i') AS hora,

                v.dniCliente,

                s.Dni,
                s.ruc,
                s.Nombre,
                s.Telefono,
                s.direccion,

                e.Nombre AS empleado

            FROM ventas v

            INNER JOIN clientes s
                ON v.dniCliente = s.Dni

            INNER JOIN caja c
                ON v.Cod_Caja = c.IdCaja

            INNER JOIN empleados e
                ON c.Cod_Empleado = e.IdEmpleado

            WHERE v.IdVenta = $noFactura
            AND v.dniCliente = $dniCliente

            LIMIT 1
        ";

        $queryventa = mysqli_query($conexionDB, $sql);


        if ($queryventa && mysqli_num_rows($queryventa) > 0) {

            $dataventa = mysqli_fetch_assoc($queryventa);

            $this->nFactura = $dataventa['IdVenta'];

            $this->fechav = $dataventa['fecha'];

            $this->horav = $dataventa['hora'];

            $this->nombresoc = $dataventa['Nombre'];

            $this->nombreven = $dataventa['empleado'];

            $this->dnisoc = $dataventa['Dni'];
            $this->rucsoc = $dataventa['ruc'];

            $this->telefonoCliente =
                $dataventa['Telefono'];

            $this->direccionCliente =
                $dataventa['direccion'];
        }

        mysqli_close($conexionDB);


        // ========================================================
        // CONFIGURACIÓN
        // ========================================================

        $this->SetTextColor(0, 0, 0);

        $this->SetDrawColor(
            $this->grisLinea[0],
            $this->grisLinea[1],
            $this->grisLinea[2]
        );


        // ========================================================
        // CABECERA PRINCIPAL
        // ========================================================

        $y = 10;


        // --------------------------------------------------------
        // LOGO
        // --------------------------------------------------------

        $this->SetXY(10, $y);

        if (file_exists('../../img/logo_ferreteria.png')) {

            $this->Image(
                '../../img/logo_ferreteria.png',
                12,
                13,
                48,
                40
            );
        }


        // --------------------------------------------------------
        // INFORMACIÓN DE EMPRESA
        // --------------------------------------------------------

        $this->SetXY(73, 11);

        $this->SetFont('Arial', 'B', 16);

        $this->SetTextColor(
            $this->azulOscuro[0],
            $this->azulOscuro[1],
            $this->azulOscuro[2]
        );

        $this->Cell(
            82,
            7,
            mb_convert_encoding(
                $this->empresaNombre,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // Descripción
        $this->SetXY(73, 19);

        $this->SetFont('Arial', 'B', 9);

        $this->SetTextColor(
            $this->azul[0],
            $this->azul[1],
            $this->azul[2]
        );

        $this->Cell(
            82,
            5,
            mb_convert_encoding(
                'SUSPENSION · DIRECCION · FRENOS',
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // Descripción comercial
        $this->SetXY(73, 25);

        $this->SetFont('Arial', 'B', 9);

        $this->SetTextColor(60, 60, 60);

        $this->Cell(
            82,
            5,
            mb_convert_encoding(
                $this->empresaDescripcion,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // Dirección
        $this->SetXY(73, 32);

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            82,
            4,
            mb_convert_encoding(
                'Direccion: ' . $this->empresaDireccion,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // Teléfono
        $this->SetXY(73, 37);

        $this->Cell(
            82,
            4,
            mb_convert_encoding(
                $this->empresaTelefono,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // Email
        $this->SetXY(73, 42);

        $this->Cell(
            82,
            4,
            mb_convert_encoding(
                $this->empresaEmail,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'L'
        );


        // --------------------------------------------------------
        // CUADRO DE NOTA DE VENTA
        // --------------------------------------------------------

        $this->SetDrawColor(
            $this->azul[0],
            $this->azul[1],
            $this->azul[2]
        );

        $this->SetLineWidth(0.6);

        $this->RoundedRect(
            150,
            10,
            50,
            42,
            3,
            'D'
        );

        $this->SetLineWidth(0.2);


        // RUC

        $this->SetXY(151, 13);

        $this->SetFont('Arial', 'B', 9);

        $this->SetTextColor(
            $this->azul[0],
            $this->azul[1],
            $this->azul[2]
        );

        $this->Cell(
            48,
            5,
            mb_convert_encoding(
                $this->empresaRuc,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1,
            'C'
        );


        // Franja NOTA DE VENTA

        $this->SetXY(153, 20);

        $this->SetFillColor(
            $this->azul[0],
            $this->azul[1],
            $this->azul[2]
        );

        $this->SetTextColor(255, 255, 255);

        $this->SetFont('Arial', 'B', 11);

        $this->RoundedRect(
            153,
            20,
            44,
            8,
            2,
            'F'
        );

        $this->SetXY(153, 20);

        $this->Cell(
            44,
            8,
            'NOTA DE VENTA',
            0,
            1,
            'C'
        );


        // Número

        $this->SetXY(151, 30);

        $this->SetFont('Arial', 'B', 12);

        $this->SetTextColor(
            180,
            75,
            75
        );

        $numeroTicket = str_pad(
            $this->nFactura,
            6,
            '0',
            STR_PAD_LEFT
        );

        $this->Cell(
            48,
            6,
            utf8_decode('N°') . $numeroTicket,
            0,
            1,
            'C'
        );


        // Fecha y hora

        $this->SetFont('Arial', '', 7.5);

        $this->SetTextColor(80, 80, 80);

        $this->SetXY(151, 37);

        $this->Cell(
            48,
            4,
            'Fecha: ' . $this->fechav,
            0,
            1,
            'C'
        );

        $this->SetXY(151, 41);

        $this->Cell(
            48,
            4,
            'Hora: ' . $this->horav,
            0,
            1,
            'C'
        );


        // ========================================================
        // LÍNEA AZUL
        // ========================================================

        $this->SetDrawColor(
            $this->azul[0],
            $this->azul[1],
            $this->azul[2]
        );

        $this->SetLineWidth(0.7);

        $this->Line(
            10,
            57,
            200,
            57
        );

        $this->SetLineWidth(0.2);


        // ========================================================
        // INFORMACIÓN DEL CLIENTE
        // ========================================================

        $this->SetFillColor(248, 249, 250);

        $this->SetDrawColor(
            $this->grisLinea[0],
            $this->grisLinea[1],
            $this->grisLinea[2]
        );

        $this->RoundedRect(
            10,
            61,
            190,
            29,
            2,
            'DF'
        );


        // TÍTULO CLIENTE

        $this->SetXY(14, 64);

        $this->SetFont('Arial', 'B', 9);

        $this->SetTextColor(
            $this->azulOscuro[0],
            $this->azulOscuro[1],
            $this->azulOscuro[2]
        );

        $this->Cell(
            120,
            5,
            'INFORMACION DEL CLIENTE',
            0,
            0
        );


        // TÍTULO VENDEDOR

        $this->Cell(
            60,
            5,
            'VENDEDOR',
            0,
            1,
            'L'
        );


        // --------------------------------------------------------
        // FILA 1
        // --------------------------------------------------------

        $this->SetXY(14, 71);

        $this->SetFont('Arial', 'B', 8);

        $this->SetTextColor(50, 50, 50);

        $this->Cell(
            18,
            5,
            'Senor(es):',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            82,
            5,
            mb_convert_encoding(
                $this->nombresoc,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            0
        );


        // Vendedor

        $this->SetFont('Arial', 'B', 8);

        $this->Cell(
            20,
            5,
            'Nombre:',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            50,
            5,
            mb_convert_encoding(
                $this->nombreven,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1
        );


        // --------------------------------------------------------
        // FILA 2
        // --------------------------------------------------------

        $this->SetXY(14, 77);

        $this->SetFont('Arial', 'B', 8);

        $this->Cell(
            18,
            5,
            'DNI:',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            20,
            5,
            $this->dnisoc,
            0,
            0
        );

        $this->SetXY(70, 77);
        //ruc
        $this->SetFont('Arial', 'B', 8);

        $this->Cell(
            18,
            5,
            'RUC:',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            20,
            5,
            $this->rucsoc,
            0,
            0
        );


        // --------------------------------------------------------
        // FILA 3
        // --------------------------------------------------------

        $this->SetXY(14, 83);

        $this->SetFont('Arial', 'B', 8);

        $this->Cell(
            18,
            5,
            'Direccion:',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            162,
            5,
            mb_convert_encoding(
                $this->direccionCliente,
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            1
        );

        $this->SetXY(70, 83);

        // Teléfono

        $this->SetFont('Arial', 'B', 8);

        $this->Cell(
            18,
            5,
            'Telefono:',
            0,
            0
        );

        $this->SetFont('Arial', '', 8);

        $this->Cell(
            162,
            5,
            $this->telefonoCliente,
            0,
            0
        );


        // ========================================================
        // DEJAR EL CURSOR PARA EL DETALLE
        // ========================================================

        $this->SetY(97);
    }


    // ============================================================
    // RECTÁNGULO REDONDEADO
    // ============================================================

    function RoundedRect(
        $x,
        $y,
        $w,
        $h,
        $r,
        $style = ''
    ) {

        $k = $this->k;

        $hp = $this->h;

        if ($style == 'F') {
            $op = 'f';
        } elseif ($style == 'FD' || $style == 'DF') {
            $op = 'B';
        } else {
            $op = 'S';
        }

        $MyArc = 4 / 3 * (sqrt(2) - 1);

        $this->_out(
            sprintf(
                '%.2F %.2F m',
                ($x + $r) * $k,
                ($hp - $y) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F l',
                ($x + $w - $r) * $k,
                ($hp - $y) * $k
            ));

        $this->_out(
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                ($x + $w - $r + $r * $MyArc) * $k,
                ($hp - $y) * $k,
                ($x + $w) * $k,
                ($hp - ($y + $r - $r * $MyArc)) * $k,
                ($x + $w) * $k,
                ($hp - ($y + $r)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F l',
                ($x + $w) * $k,
                ($hp - ($y + $h - $r)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                ($x + $w) * $k,
                ($hp - ($y + $h - $r + $r * $MyArc)) * $k,
                ($x + $w - $r + $r * $MyArc) * $k,
                ($hp - ($y + $h)) * $k,
                ($x + $w - $r) * $k,
                ($hp - ($y + $h)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F l',
                ($x + $r) * $k,
                ($hp - ($y + $h)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                ($x + $r - $r * $MyArc) * $k,
                ($hp - ($y + $h)) * $k,
                $x * $k,
                ($hp - ($y + $h - $r + $r * $MyArc)) * $k,
                $x * $k,
                ($hp - ($y + $h - $r)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F l',
                $x * $k,
                ($hp - ($y + $r)) * $k
            )
        );

        $this->_out(
            sprintf(
                '%.2F %.2F %.2F %.2F %.2F %.2F c',
                $x * $k,
                ($hp - ($y + $r - $r * $MyArc)) * $k,
                ($x + $r - $r * $MyArc) * $k,
                ($hp - $y) * $k,
                ($x + $r) * $k,
                ($hp - $y) * $k
            )
        );

        $this->_out($op);
    }


    // ============================================================
    // PIE DE PÁGINA
    // ============================================================

    function Footer()
    {
        $this->SetY(-15);

        $this->SetFont('Arial', 'I', 7);

        $this->SetTextColor(120, 120, 120);

        $this->Cell(
            0,
            5,
            mb_convert_encoding(
                'Gracias por su compra',
                'ISO-8859-1',
                'UTF-8'
            ),
            0,
            0,
            'C'
        );
    }
}
?>