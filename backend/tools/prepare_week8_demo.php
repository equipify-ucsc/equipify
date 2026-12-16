<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../tests/week8_fixture.php';
$f=week8Fixture();
file_put_contents(__DIR__.'/../../tmp/week8-fixture.json',json_encode($f,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo 'READY: synthetic Week 8 analytics database '.$f['database']."; no rental, finance or maintenance data fabricated.\n";
