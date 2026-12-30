<?php

declare(strict_types=1);

$stopping = false;
$requestStop = static function () use (&$stopping): void {
    $stopping = true;
};

if (function_exists('sapi_windows_set_ctrl_handler')) {
    sapi_windows_set_ctrl_handler($requestStop);
} elseif (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, $requestStop);
    pcntl_signal(SIGTERM, $requestStop);
}

$projectRoot = dirname(__DIR__);
$commands = [
    'Web server' => [PHP_BINARY, '-S', '127.0.0.1:8000', '-t', $projectRoot.'/public'],
    'Messenger worker' => [PHP_BINARY, __DIR__.'/console', 'messenger:consume', 'async', '-vv'],
];
$processes = [];
$exitCode = 0;

try {
    foreach ($commands as $name => $command) {
        if ($stopping) {
            break;
        }

        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $projectRoot);
        if ($process === false) {
            fwrite(STDERR, "Could not start {$name}.\n");
            $exitCode = 1;
            break;
        }

        $processes[$name] = $process;
    }

    while (!$stopping && $exitCode === 0) {
        foreach ($processes as $name => $process) {
            $status = proc_get_status($process);
            if (!$status['running'] && !$stopping) {
                $exitCode = max(1, $status['exitcode']);
                fwrite(STDERR, "{$name} stopped (exit code {$exitCode}).\n");
                break;
            }
        }

        if (!$stopping && $exitCode === 0) {
            usleep(200_000);
        }
    }
} finally {
    foreach ($processes as $process) {
        if (proc_get_status($process)['running']) {
            proc_terminate($process);
        }
    }

    foreach ($processes as $process) {
        proc_close($process);
    }
}

exit($exitCode);
