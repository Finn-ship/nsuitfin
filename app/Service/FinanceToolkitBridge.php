<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

final class FinanceToolkitBridge implements AnalysisCalculator
{
    /**
     * @param array<int,array{id:int,code:string,start_date:string,end_date:string,data:array<string,string>}> $exercises
     * @param array<int,array{id:int,code:string}> $analyses
     * @return array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>}>}>
     */
    public function calculate(array $exercises, array $analyses): array
    {
        $root = dirname(__DIR__, 2);
        $windowsPython = $root . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'FinanceToolkit' . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
        $unixPython = $root . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'FinanceToolkit' . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python';
        $python = PHP_OS_FAMILY === 'Windows' ? $windowsPython : $unixPython;
        $bridge = $root . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . 'nsuitfin_analysis.py';

        if (!is_file($python) || !is_file($bridge)) {
            throw new RuntimeException('Le moteur d’analyse n’est pas disponible.');
        }
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Le moteur d’analyse ne peut pas être démarré sur ce serveur.');
        }

        try {
            $payload = json_encode([
                'exercises' => $exercises,
                'analyses' => $analyses,
            ], JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Les données ne peuvent pas être transmises au moteur d’analyse.', 0, $exception);
        }

        $pipes = [];
        $process = proc_open(
            [$python, $bridge],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Impossible de démarrer le moteur d’analyse.');
        }

        $offset = 0;
        $payloadLength = strlen($payload);
        while ($offset < $payloadLength) {
            $written = fwrite($pipes[0], substr($payload, $offset));
            if ($written === false || $written === 0) {
                fclose($pipes[0]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_terminate($process);
                proc_close($process);
                throw new RuntimeException('Les données ne peuvent pas être transmises au moteur d’analyse.');
            }
            $offset += $written;
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || !is_string($output) || $output === '') {
            throw new RuntimeException('Le calcul des indicateurs a échoué.');
        }

        try {
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Le moteur a renvoyé un résultat invalide.', 0, $exception);
        }

        if (!is_array($decoded) || !isset($decoded['analyses']) || !is_array($decoded['analyses'])) {
            throw new RuntimeException('Le moteur a renvoyé un résultat invalide.');
        }

        /** @var array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>}>}> $result */
        $result = $decoded['analyses'];
        return $result;
    }
}
