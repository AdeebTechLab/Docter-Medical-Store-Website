<?php
/**
 * File:   medicare/includes/init.php
 * Role:   One include that boots everything. Every page starts with:
 *         require_once __DIR__ . '/includes/init.php';
 *         (pages inside admin/ or user/ use '/../includes/init.php')
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
