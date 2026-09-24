<?php 
    include "../../conexion.php";

    $tipofiltro = isset($_GET['tipo']) ? $_GET['tipo'] : null;

    if($tipofiltro == 'dni'){
        $dniCliente = isset($_GET['dni']) ? $_GET['dni'] : null;
        if ($dniCliente !== null) {
            $query = $conexionDB->prepare("
                SELECT *
                FROM clientes
                WHERE Dni = ?
            ");
    
            if ($query) {
                $query->bind_param("i", $dniCliente);
    
                if ($query->execute()) {
                    $result = $query->get_result();
                    $data = $result->fetch_assoc();
    
                    header('Content-Type: application/json');
                    echo json_encode($data);
    
                    $query->close();
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(["error" => "Error en la ejecución de la consulta"]);
                }
            } else {
                header('Content-Type: application/json');
                echo json_encode(["error" => "Error en la preparación de la consulta"]);
            }
    
            $conexionDB->close();
        } else {
            header('Content-Type: application/json');
            echo json_encode(["error" => "idPrestamo no especificado"]);
        }
    }else if($tipofiltro == 'ruc'){
        $rucCliente = isset($_GET['ruc']) ? $_GET['ruc'] : null;
        if ($rucCliente !== null) {
            $query = $conexionDB->prepare("
                SELECT *
                FROM clientes
                WHERE ruc = ?
            ");
    
            if ($query) {
                $query->bind_param("s", $rucCliente);
    
                if ($query->execute()) {
                    $result = $query->get_result();
                    $data = $result->fetch_assoc();
    
                    header('Content-Type: application/json');
                    echo json_encode($data);
    
                    $query->close();
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(["error" => "Error en la ejecución de la consulta"]);
                }
            } else {
                header('Content-Type: application/json');
                echo json_encode(["error" => "Error en la preparación de la consulta"]);
            }
    
            $conexionDB->close();
        } else {
            header('Content-Type: application/json');
            echo json_encode(["error" => "idPrestamo no especificado"]);
        }
    }else if($tipofiltro == 'nombre'){
        $nombreCliente = isset($_GET['nombre']) ? $_GET['nombre'] : null;
        if ($nombreCliente !== null) {
            $query = $conexionDB->prepare("
                SELECT *
                FROM clientes
                WHERE Nombre LIKE ?
            ");
    
            if ($query) {
                $query->bind_param("s", $nombreCliente);
    
                if ($query->execute()) {
                    $result = $query->get_result();
                    $data = $result->fetch_assoc();
    
                    header('Content-Type: application/json');
                    echo json_encode($data);
    
                    $query->close();
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(["error" => "Error en la ejecución de la consulta"]);
                }
            } else {
                header('Content-Type: application/json');
                echo json_encode(["error" => "Error en la preparación de la consulta"]);
            }
    
            $conexionDB->close();
        } else {
            header('Content-Type: application/json');
            echo json_encode(["error" => "idPrestamo no especificado"]);
        }
    }
?>