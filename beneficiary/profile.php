<?php
declare(strict_types=1);

require __DIR__ . '/../includes/init.php';
require_role('beneficiary');
require_once __DIR__ . '/../includes/profile_page.php';

render_profile_page('profile.php');
