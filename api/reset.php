<?php
header('Content-Type: application/json');
require 'gestor_json.php';

modificarPartida(function() {
    return estadoInicial();
});

echo json_encode(['ok' => true]);