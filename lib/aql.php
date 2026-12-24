<?php
// Lestvica kakovosti zraka (airQualityLevel), po uradni BleBox airSensor
// OpenAPI specifikaciji (poljska GIO\u015a lestvica): technical.blebox.eu/openapi_airsensor/
// 1 Very Good, 2 Good, 3 Moderate, 4 Sufficient, 5 Bad, 6 Very Bad.
// Prej\u0161nja razli\u010dica te datoteke je napa\u010dno predpostavljala samo 4 stopnje - popravljeno
// po najdbi prave specifikacije (2026-12-24).

function aql_label(?int $level): string {
    return match ($level) {
        1 => 'Odlično',
        2 => 'Dobro',
        3 => 'Zmerno',
        4 => 'Zadovoljivo',
        5 => 'Slabo',
        6 => 'Zelo slabo',
        default => 'Ni podatka',
    };
}

function aql_color(?int $level): string {
    return match ($level) {
        1 => '#22c55e',
        2 => '#84cc16',
        3 => '#eab308',
        4 => '#f59e0b',
        5 => '#ef4444',
        6 => '#991b1b',
        default => '#9ca3af',
    };
}
