<?php
/**
 * Return the current session token after requests to legacy frontend endpoints.
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

pearJson(['success' => true]);
