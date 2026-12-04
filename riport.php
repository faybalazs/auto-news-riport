<?php
declare(strict_types=1);

/**
 * Régi riportcím (0.20.0): riport.php?t=<kulcs>. Az új cím index.php?p=riport&t=<kulcs>; ez a fájl a már kiküldött linkek miatt marad.
 */

/** @var \Xperion\App $app */
$app = require __DIR__ . '/app/bootstrap.php';
\Xperion\Web\Http::securityHeaders();
\Xperion\Web\ReportPage::render($app, (string) ($_GET['t'] ?? ''));
