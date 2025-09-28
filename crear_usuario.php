<?php
// crear_usuario.php
require 'db.php'; // conexión PDO

// Obtener parámetros desde la URL (ejemplo: crear_usuario.php?user=dany3d&pass=Portman0906198!&nombre=Dany&rol=admin)
$username = $_GET['user'] ?? null;
$passwordPlain = $_GET['pass'] ?? null;
$nombre = $_GET['nombre'] ?? null;
$rol = $_GET['rol'] ?? 'admin'; // por defecto será admin

if (!$username || !$passwordPlain || !$nombre) {
    die("⚠️ Faltan parámetros. Usa: crear_usuario.php?user=USUARIO&pass=CONTRASEÑA&nombre=NOMBRE&rol=admin");
}

// Generar hash seguro
$hash = password_hash($passwordPlain, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("
        INSERT INTO usuarios (username, password, nombre, rol, creado_en) 
        VALUES (:u, :p, :n, :r, NOW())
    ");
    $stmt->execute([
        ':u' => $username,
        ':p' => $hash,
        ':n' => $nombre,
        ':r' => $rol
    ]);

    echo "✅ Usuario creado correctamente: $username";
} catch (PDOException $e) {
    echo "❌ Error al crear usuario: " . $e->getMessage();
}
