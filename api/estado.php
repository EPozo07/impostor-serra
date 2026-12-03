<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$jugadorId = $_GET['jugador_id'] ?? '';
$datos = leerPartida();

// Comprobamos si este jugador sigue en la partida (por si el admin reseteó la sala)
$registrado = false;
foreach ($datos['jugadores'] as $j) {
    if ($j['id'] === $jugadorId) {
        $registrado = true;
        break;
    }
}

$esImpostor = ($jugadorId !== '' && $jugadorId === $datos['impostor_id']);

// Devolvemos solo lo que cada móvil debe saber
echo json_encode([
    'registrado' => $registrado,
    'estado' => $datos['estado'],
    'es_impostor' => $esImpostor,
    'palabra' => $esImpostor ? null : $datos['palabra_secreta'], // El impostor recibe null
    'pista' => $esImpostor ? $datos['pista_impostor'] : null,   // Los normales reciben null
    'resultado_final' => $datos['resultado_final'],
    'jugadores' => $datos['jugadores'],
    'total_votos' => count($datos['votos']),
    'ya_vote' => isset($datos['votos'][$jugadorId])
], JSON_UNESCAPED_UNICODE);
