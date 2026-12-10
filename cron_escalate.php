<?php
/* Optional: run from the command line or a scheduler (Windows Task Scheduler / cron), e.g. once an hour:
   php C:\xampp\htdocs\sccms\cron_escalate.php                                                           */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command line only.'); }
require __DIR__ . '/config.php';
require __DIR__ . '/inc/escalate.php';
echo 'Escalated ' . run_escalations() . " complaint(s).\n";
