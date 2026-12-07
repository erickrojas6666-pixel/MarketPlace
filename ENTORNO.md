# Cómo se ejecutó la suite completa (Laravel real)

El zip `_env.zip` trae vendor/, config/ y migraciones, pero no `artisan`, `phpunit.xml` ni `composer.json`.
Se añadió lo mínimo en una COPIA de trabajo (el código de app/ no se tocó):

1. PHP 8.6 (conda-forge): las dependencias (Symfony 8) exigen PHP >= 8.4.1.
   micromamba create -p /opt/php -c conda-forge php
2. `phpunit.xml` (incluido): SQLite en memoria, cache/sesión en array, bcrypt rounds=4.
3. `composer.json` mínimo (solo para que Laravel lea el namespace App\).
4. Migración database/migrations/2026_11_09_000003_create_direcciones_table.php: en SQLite usa text() en lugar de
   geography()+spatialIndex() (esos tipos sólo existen en MySQL/PostGIS). Ninguna prueba ni código usa esa columna.
5. Limitación: este PHP no trae la extensión GD → 44 pruebas de fotos/documentos no pueden pasar aquí.

Ejecutar:  php -d memory_limit=2G vendor/bin/phpunit --no-coverage
Sólo la auditoría HTTP:  ... --filter AuditoriaHttpTest --testdox
