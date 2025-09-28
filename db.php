<?php
// db.php
$host = "localhost";
$dbname = "minuma_db"; // nombre de la base de datos
$username = "minuma";     // usuario MySQL
$password = "Portman0906198!";         // contraseña MySQL (en XAMPP suele ir vacío)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}
?>
