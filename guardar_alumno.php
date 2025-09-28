<?php
header('Content-Type: application/json');
require 'db.php';

$response = ['success' => false, 'errors' => [], 'data' => null];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['errors'][] = "Acceso no permitido";
    echo json_encode($response); exit;
}

// Recibir: puede venir como form-serialized (alumno[]), o enviar JSON.
// Si usas $.ajax with data: {alumno: formArray, tutores: [...], grupos: [...]}
// adaptamos:
$alumnoRaw = $_POST['alumno'] ?? null;     // si form serialized como array
$tutores = $_POST['tutores'] ?? [];        // array
$grupos = $_POST['grupos'] ?? [];          // array

// Si usaste contentType: 'application/json' necesitarías json_decode(file_get_contents('php://input'))
// Asegúrate de enviar el formato que quieras. Aquí asumimos el esquema previo.

function validarCURP($curp){
    return preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[0-9]{2}$/', $curp);
}

// Convertir alumno serializado (array de {name:, value:})
$alumno = [];
if (is_array($alumnoRaw)) {
    foreach ($alumnoRaw as $pair) {
        // si vino como array de {name:value}
        if (is_array($pair) && isset($pair['name'])) {
            $alumno[$pair['name']] = $pair['value'];
        }
    }
} else {
    // intentar leer campos directos (por compatibilidad)
    $alumno = [
        'matricula' => $_POST['matricula'] ?? '',
        'nombre_alumno' => $_POST['nombre_alumno'] ?? '',
        'apellidos_alumno' => $_POST['apellidos_alumno'] ?? '',
        'fecha_nacimiento' => $_POST['fecha_nacimiento'] ?? '',
        'tipo_sangre' => $_POST['tipo_sangre'] ?? '',
        'curp' => strtoupper($_POST['curp'] ?? '')
    ];
}

// Sanitizar
$matricula = trim($alumno['matricula'] ?? '');
$nombre_alumno = trim($alumno['nombre_alumno'] ?? '');
$apellidos_alumno = trim($alumno['apellidos_alumno'] ?? '');
$fecha_nacimiento = $alumno['fecha_nacimiento'] ?? '';
$tipo_sangre = trim($alumno['tipo_sangre'] ?? '');
$curp = strtoupper(trim($alumno['curp'] ?? ''));

// Validaciones básicas
if (!$matricula || !$nombre_alumno || !$apellidos_alumno || !$fecha_nacimiento || !$curp) {
    $response['errors'][] = "Todos los campos obligatorios del alumno son requeridos.";
}
if (!validarCURP($curp)) {
    $response['errors'][] = "CURP inválida.";
}

// Validar tutores (array de objects)
$validTutores = [];
if (!is_array($tutores)) $tutores = [];
foreach ($tutores as $t) {
    $n = trim($t['nombre'] ?? '');
    $a = trim($t['apellidos'] ?? '');
    $tel = trim($t['telefono'] ?? '');
    $mail = trim($t['correo'] ?? '');
    if ($n === '' || $a === '') {
        $response['errors'][] = "Cada tutor debe incluir nombre y apellidos.";
        break;
    }
    if ($tel && !preg_match('/^\d{10}$/', $tel)) {
        $response['errors'][] = "Teléfono de tutor inválido: $tel";
        break;
    }
    if ($mail && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        $response['errors'][] = "Correo de tutor inválido: $mail";
        break;
    }
    $validTutores[] = ['nombre'=>$n,'apellidos'=>$a,'telefono'=>$tel,'correo'=>$mail];
}

// Validar grupos (array). Pueden venir como {id_grupo: N} o como datos para crear.
$validGrupos = [];
if (!is_array($grupos)) $grupos = [];
foreach ($grupos as $g) {
    if (isset($g['id_grupo']) && intval($g['id_grupo'])>0) {
        $validGrupos[] = ['id_grupo'=>intval($g['id_grupo'])];
    } else {
        // datos para crear
        $grado = trim($g['grado'] ?? '');
        $nivel = trim($g['nivel_escolar'] ?? '');
        $ident = trim($g['identificador'] ?? '');
        $ciclo = trim($g['ciclo_escolar'] ?? '');
        $tipo_periodo = $g['tipo_periodo'] ?? 'anual';
        $fecha_inicio = $g['fecha_inicio'] ?? null;
        $fecha_fin = $g['fecha_fin'] ?? null;

        if (!$grado || !$nivel) {
            $response['errors'][] = "Si se crea un grupo nuevo debe tener 'grado' y 'nivel_escolar'.";
            break;
        }
        $validGrupos[] = [
            'nuevo' => true,
            'grado' => $grado,
            'nivel_escolar' => $nivel,
            'identificador' => $ident,
            'ciclo_escolar' => $ciclo,
            'tipo_periodo' => $tipo_periodo,
            'fecha_inicio' => $fecha_inicio,
            'fecha_fin' => $fecha_fin
        ];
    }
}

if (!empty($response['errors'])) {
    echo json_encode($response); exit;
}

// Ahora la transacción: insertar alumno, tutores (si no existen?), y relaciones
try {
    $pdo->beginTransaction();

    // 1) Insertar alumno (si no existe) o actualizar si ya existe (opcional)
    $stmtCheck = $pdo->prepare("SELECT matricula FROM alumnos WHERE matricula = :m LIMIT 1");
    $stmtCheck->execute([':m'=>$matricula]);
    $existe = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($existe) {
        // Si prefieres bloquear la duplicación, puedes devolver error; aquí actualizamos datos básicos
        $stmtUpd = $pdo->prepare("UPDATE alumnos SET nombre = :nombre, apellidos = :apellidos, fecha_nacimiento = :fn, tipo_sangre = :ts, curp = :curp WHERE matricula = :m");
        $stmtUpd->execute([
            ':nombre' => $nombre_alumno,
            ':apellidos' => $apellidos_alumno,
            ':fn' => $fecha_nacimiento,
            ':ts' => $tipo_sangre,
            ':curp' => $curp,
            ':m' => $matricula
        ]);
    } else {
        $stmtIns = $pdo->prepare("INSERT INTO alumnos (matricula, nombre, apellidos, fecha_nacimiento, tipo_sangre, curp, creado_en) VALUES (:m, :nombre, :apellidos, :fn, :ts, :curp, NOW())");
        $stmtIns->execute([
            ':m' => $matricula,
            ':nombre' => $nombre_alumno,
            ':apellidos' => $apellidos_alumno,
            ':fn' => $fecha_nacimiento,
            ':ts' => $tipo_sangre,
            ':curp' => $curp
        ]);
    }

    // 2) Procesar tutores: insertar siempre como nuevos (si quieres buscar por nombre+email para evitar duplicados, lo podemos ajustar)
    $tutorIds = [];
    foreach ($validTutores as $t) {
        // Insert tutor
        $stmtT = $pdo->prepare("INSERT INTO tutores (nombre, apellidos, telefono, correo, creado_en) VALUES (:n, :a, :tel, :mail, NOW())");
        $stmtT->execute([
            ':n' => $t['nombre'],
            ':a' => $t['apellidos'],
            ':tel' => $t['telefono'],
            ':mail' => $t['correo']
        ]);
        $tutorIds[] = $pdo->lastInsertId();
    }

    // 3) Procesar grupos: crear si vienen como nuevos; guardar ids en $grupoIds
    $grupoIds = [];
    foreach ($validGrupos as $g) {
        if (isset($g['id_grupo'])) {
            $grupoIds[] = $g['id_grupo'];
        } else if (!empty($g['nuevo'])) {
            // Insert nuevo grupo
            $stmtG = $pdo->prepare("INSERT INTO grupos (grado, nivel_escolar, identificador, ciclo_escolar, tipo_periodo, fecha_inicio, fecha_fin, creado_en) VALUES (:grado, :nivel, :ident, :ciclo, :tipo, :fi, :ff, NOW())");
            $stmtG->execute([
                ':grado' => $g['grado'],
                ':nivel' => $g['nivel_escolar'],
                ':ident' => $g['identificador'],
                ':ciclo' => $g['ciclo_escolar'],
                ':tipo' => $g['tipo_periodo'],
                ':fi' => $g['fecha_inicio'],
                ':ff' => $g['fecha_fin']
            ]);
            $grupoIds[] = $pdo->lastInsertId();
        }
    }

    // 4) Relacionar alumno <-> tutores (tabla alumno_tutor), y alumno <-> grupos (tabla alumno_grupo)
    // Relacionar tutores
    foreach ($tutorIds as $idt) {
        // insertar relacion en alumno_tutor (si usas esa tabla)
        $stmtRel = $pdo->prepare("INSERT INTO alumno_tutor (matricula, id_tutor) VALUES (:m, :idt) ON DUPLICATE KEY UPDATE matricula=matricula");
        $stmtRel->execute([':m'=>$matricula, ':idt'=>$idt]);
    }

    // Relacionar grupos
    foreach ($grupoIds as $idg) {
        $stmtRelG = $pdo->prepare("INSERT INTO alumno_grupo (matricula, id_grupo, fecha_asignacion) VALUES (:m, :idg, NOW()) ON DUPLICATE KEY UPDATE fecha_asignacion = fecha_asignacion");
        $stmtRelG->execute([':m'=>$matricula, ':idg'=>$idg]);
    }

    $pdo->commit();
    $response['success'] = true;
    $response['message'] = "Alumno y asignaciones guardadas correctamente.";
    echo json_encode($response);
    exit;

} catch (PDOException $ex) {
    $pdo->rollBack();
    $response['errors'][] = "Error BD: " . $ex->getMessage();
    echo json_encode($response);
    exit;
}
