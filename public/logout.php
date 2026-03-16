<?php
require_once dirname(__DIR__) . '/config.php';
session_destroy();
header('Location: login.php');
exit;