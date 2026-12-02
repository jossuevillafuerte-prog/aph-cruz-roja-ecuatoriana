<?php

return [
    'tiles' => env('APH_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'attribution' => env('APH_MAP_ATTRIBUTION', '© OpenStreetMap contributors'),
    // Dirección automática desde el punto marcado: envía solo coordenadas redondeadas al proveedor externo.
    'reverse_geocoding' => (bool) env('APH_REVERSE_GEOCODING', true),
    // Decimales enviados: 3 ≈ 110 m, 4 ≈ 11 m. Las coordenadas guardadas en la ficha no se redondean.
    'reverse_precision' => max(2, min(5, (int) env('APH_REVERSE_PRECISION', 3))),
];
