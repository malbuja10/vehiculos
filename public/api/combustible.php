<?php
// API b) Descargar al servidor los consumos de combustible llenados sin Internet.
// POST con "Authorization: Bearer <token>":
//   {"consumos": [{"id_app": "...", "vehiculo_id": 3 | "placa": "PEA-1234", "fecha": "2026-11-20",
//                  "km_inicial": 10500, "km_final": 10780, "numero_vale": "001234", "valor_total": 45.60,
//                  "tipo_combustible": "diesel", "galones": 16.3}]}
// "galones" es opcional (sirve para calcular el rendimiento real). Reenviar no duplica.
declare(strict_types=1);
require __DIR__ . '/../../src/api.php';

api_descarga('consumos', 'registrar_consumo');
