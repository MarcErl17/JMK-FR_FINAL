<?php
require_once __DIR__ . '/includes/auth.php';
auth_boot();
logout_user();
session_start_secure();            // fresh session just to carry the confirmation message
flash_set('success', 'You have been logged out.');
redirect('login.php');
