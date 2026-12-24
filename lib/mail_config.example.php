<?php
// Primer konfiguracije za odhodno po\u0161to (alert obvestila sosedom).
// Skopiraj v mail_config.php (ta datoteka je v .gitignore, se NE objavi) in izpolni.

return [
    'smtp_host'     => 'smtp.gmail.com',
    'smtp_port'     => 587,
    'smtp_user'     => 'your-account@gmail.com',
    'smtp_password' => 'app-password-here',
    'from_email'    => 'your-account@gmail.com',
    'from_name'     => 'Lancovo - kakovost zraka',
];
