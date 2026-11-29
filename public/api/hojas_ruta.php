<?php
// API c) Descargar al servidor las hojas de ruta llenadas sin Internet.
// POST con "Authorization: Bearer <token>":
//   {"hojas": [{"id_app": "...", "vehiculo_id": 3 | "placa": "PEA-1234", "fecha": "2026-11-20",
//               "hora_ingreso": "08:15", "km_inicio": 10500, "lugar_destino": "Planta El Placer",
//               "hora_fin": "12:40", "km_fin": 10562, "observaciones": "..."}]}
// "hora_fin" y "km_fin" pueden ir vacios si el viaje no se cerro. Reenviar no duplica.
declare(strict_types=1);
require __DIR__ . '/../../src/api.php';

api_descarga('hojas', 'registrar_hoja_ruta');
