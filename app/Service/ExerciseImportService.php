<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use InvalidArgumentException;
use PharData;
use Throwable;

final class ExerciseImportService
{
    private const MAX_FILE_SIZE = 5242880;
    private const MAX_UNCOMPRESSED_SIZE = 20971520;
    private const MAX_ROWS = 10000;
    private const HEADERS = ['code_rubrique', 'libelle', 'nom_entite', 'code_exercice', 'montant'];

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Import a CSV or XLSX file after validating every row.
     * Existing amounts for rubrics included in the file are updated.
     *
     * @throws InvalidArgumentException When the file or a row is invalid.
     */
    public function importFile(string $path, string $extension, int $exerciseId, int $entityId): int
    {
        if (!is_file($path) || filesize($path) === false || filesize($path) < 1 || filesize($path) > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException('Le fichier est vide ou dépasse la taille maximale de 5 Mo.');
        }
        if ($extension !== 'csv' && $extension !== 'xlsx') {
            throw new InvalidArgumentException('Choisissez un fichier CSV ou Excel au format .xlsx.');
        }

        $exercise = $this->db->fetchRow(
            'SELECT exercises.code AS exercise_code, entities.name AS entity_name '
            . 'FROM exercises INNER JOIN entities ON entities.id = exercises.entity_id '
            . 'WHERE exercises.id = ? AND exercises.entity_id = ?',
            [$exerciseId, $entityId]
        );
        if ($exercise === null) {
            throw new InvalidArgumentException('Exercice introuvable pour cette entité.');
        }
        $exerciseData = $exercise->getData();
        $expectedExerciseCode = (string) $exerciseData['exercise_code'];
        $expectedEntityName = (string) $exerciseData['entity_name'];

        $rows = $extension === 'csv' ? $this->readCsv($path) : $this->readXlsx($path);
        if ($rows === []) {
            throw new InvalidArgumentException('Le fichier ne contient aucune ligne de données.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('Le fichier dépasse la limite de 10 000 lignes.');
        }

        $validated = [];
        $seenRubrics = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            if ($this->isBlankRow($row)) {
                throw new InvalidArgumentException('La ligne ' . $line . ' est vide. Supprimez les lignes vides puis réessayez.');
            }
            if (count($row) !== count(self::HEADERS)) {
                throw new InvalidArgumentException('La ligne ' . $line . ' doit contenir exactement cinq colonnes.');
            }
            foreach ($row as $value) {
                if (trim($value) === '') {
                    throw new InvalidArgumentException('La ligne ' . $line . ' contient une cellule vide.');
                }
            }

            [$rubricCode, , $entityName, $exerciseCode, $rawAmount] = array_map('trim', $row);
            if ($exerciseCode !== $expectedExerciseCode) {
                throw new InvalidArgumentException('Le code exercice de la ligne ' . $line . ' ne correspond pas à l’exercice sélectionné.');
            }
            if ($entityName !== $expectedEntityName) {
                throw new InvalidArgumentException('Le nom de l’entité de la ligne ' . $line . ' ne correspond pas à l’entité sélectionnée.');
            }

            $rubric = $this->db->fetchRow('SELECT id FROM financial_data_requirements WHERE code = ?', [$rubricCode]);
            if ($rubric === null) {
                throw new InvalidArgumentException('Le code rubrique « ' . $rubricCode . ' » de la ligne ' . $line . ' est inconnu.');
            }
            $rubricId = (int) $rubric->getData()['id'];
            if (isset($seenRubrics[$rubricId])) {
                throw new InvalidArgumentException('Le code rubrique « ' . $rubricCode . ' » apparaît plusieurs fois dans le fichier.');
            }
            $seenRubrics[$rubricId] = true;

            $amount = str_replace(',', '.', $rawAmount);
            if (preg_match('/^-?\d{1,16}(?:\.\d{1,4})?$/', $amount) !== 1) {
                throw new InvalidArgumentException('Le montant de la ligne ' . $line . ' doit être un nombre (quatre décimales maximum).');
            }
            $validated[] = ['rubric_id' => $rubricId, 'amount' => $amount];
        }

        $this->db->beginTransaction();
        try {
            foreach ($validated as $row) {
                $existing = $this->db->fetchRow(
                    'SELECT id FROM exercice_donnee WHERE exercice_id = ? AND rubrique_id = ?',
                    [$exerciseId, $row['rubric_id']]
                );
                if ($existing !== null) {
                    $this->db->runQuery(
                        'UPDATE exercice_donnee SET montant = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                        [$row['amount'], (int) $existing->getData()['id']]
                    );
                } else {
                    $this->db->runQuery(
                        'INSERT INTO exercice_donnee (exercice_id, rubrique_id, montant) VALUES (?, ?, ?)',
                        [$exerciseId, $row['rubric_id'], $row['amount']]
                    );
                }
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }

        return count($validated);
    }

    /** @return array<int,array<int,string>> */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException('Impossible de lire le fichier CSV.');
        }
        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) return [];
            $delimiter = $this->detectDelimiter($firstLine);
            rewind($handle);
            $rows = [];
            $line = 0;
            while (($row = fgetcsv($handle, 100000, $delimiter, '"', '')) !== false) {
                $line++;
                $normalized = array_map(static function ($value): string {
                    return is_string($value) ? trim($value) : '';
                }, $row);
                if ($line === 1 && isset($normalized[0])) {
                    $normalized[0] = preg_replace('/^\xEF\xBB\xBF/', '', $normalized[0]) ?? $normalized[0];
                }
                if ($line === 1) {
                    if ($normalized !== self::HEADERS) {
                        throw new InvalidArgumentException('Les colonnes doivent être exactement : ' . implode(' | ', self::HEADERS) . '.');
                    }
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('Le fichier dépasse la limite de 10 000 lignes.');
                }
                $rows[] = $normalized;
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /** @return array<int,array<int,string>> */
    private function readXlsx(string $path): array
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'nsuitfin-xlsx-');
        if ($zipPath === false) {
            throw new InvalidArgumentException('Impossible de préparer le classeur Excel.');
        }
        $archivePath = $zipPath . '.zip';
        if (!rename($zipPath, $archivePath)) {
            @unlink($zipPath);
            throw new InvalidArgumentException('Impossible de préparer le classeur Excel.');
        }

        try {
            if (!copy($path, $archivePath)) {
                throw new InvalidArgumentException('Impossible de lire le classeur Excel.');
            }
            try {
                $archive = new PharData($archivePath);
            } catch (Throwable $exception) {
                throw new InvalidArgumentException('Le fichier Excel .xlsx est invalide.', 0, $exception);
            }

            $uncompressedBytes = 0;
            $entryCount = 0;
            foreach (new \RecursiveIteratorIterator($archive) as $entry) {
                $entryCount++;
                $uncompressedBytes += $entry->getSize();
                if ($entryCount > 1000 || $uncompressedBytes > self::MAX_UNCOMPRESSED_SIZE) {
                    throw new InvalidArgumentException('Le classeur Excel dépasse les limites de contenu autorisées.');
                }
            }

            $workbookXml = $this->archiveContent($archive, 'xl/workbook.xml');
            $relationshipsXml = $this->archiveContent($archive, 'xl/_rels/workbook.xml.rels');
            $workbook = $this->parseXml($workbookXml);
            $relationships = $this->parseXml($relationshipsXml);
            $workbook->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $sheetNodes = $workbook->xpath('//m:sheets/m:sheet');
            if (!is_array($sheetNodes) || !isset($sheetNodes[0])) {
                throw new InvalidArgumentException('Le classeur Excel ne contient aucune feuille.');
            }
            $relationshipId = (string) $sheetNodes[0]->attributes('r', true)['id'];
            $relationships->registerXPathNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $relationshipNodes = $relationships->xpath('//p:Relationship');
            $sheetTarget = null;
            if (is_array($relationshipNodes)) {
                foreach ($relationshipNodes as $relationship) {
                    if ((string) $relationship['Id'] === $relationshipId) {
                        $sheetTarget = (string) $relationship['Target'];
                        break;
                    }
                }
            }
            if ($sheetTarget === null || $sheetTarget === '') {
                throw new InvalidArgumentException('La première feuille Excel est introuvable.');
            }
            $sheetPath = $this->normalizeSheetPath($sheetTarget);
            $sheet = $this->parseXml($this->archiveContent($archive, $sheetPath));
            $sharedStrings = $this->readSharedStrings($archive);
            $sheet->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $rowNodes = $sheet->xpath('//m:sheetData/m:row');
            if (!is_array($rowNodes) || $rowNodes === []) return [];

            $rows = [];
            foreach ($rowNodes as $rowIndex => $rowNode) {
                $rowNode->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $values = ['', '', '', '', ''];
                $cells = $rowNode->xpath('./m:c');
                foreach (is_array($cells) ? $cells : [] as $cell) {
                    $cell->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    $reference = (string) $cell['r'];
                    if (preg_match('/^([A-Z]+)\d+$/', $reference, $matches) !== 1) continue;
                    $column = $this->columnNumber($matches[1]);
                    if ($column < 1 || $column > 5) continue;
                    $type = (string) $cell['t'];
                    if ($type === 'inlineStr') {
                        $textNodes = $cell->xpath('.//m:t');
                        $value = '';
                        if (is_array($textNodes)) foreach ($textNodes as $textNode) $value .= (string) $textNode;
                    } else {
                        $cellValues = $cell->xpath('./m:v');
                        $value = $cellValues !== false && isset($cellValues[0]) ? (string) $cellValues[0] : '';
                        if ($type === 's') $value = $sharedStrings[(int) $value] ?? '';
                    }
                    $values[$column - 1] = trim($value);
                }
                if ($rowIndex === 0) {
                    if ($values !== self::HEADERS) {
                        throw new InvalidArgumentException('Les colonnes doivent être exactement : ' . implode(' | ', self::HEADERS) . '.');
                    }
                    continue;
                }
                $rows[] = $values;
                if (count($rows) > self::MAX_ROWS) {
                    throw new InvalidArgumentException('Le fichier dépasse la limite de 10 000 lignes.');
                }
            }
            return $rows;
        } finally {
            @unlink($archivePath);
        }
    }

    /** @param array<int,string> $row */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim($value) !== '') return false;
        }
        return true;
    }

    private function detectDelimiter(string $line): string
    {
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        if ($counts[$delimiter] === 0) {
            throw new InvalidArgumentException('Séparateur CSV introuvable. Utilisez des virgules, des points-virgules ou des tabulations.');
        }
        return $delimiter;
    }

    private function archiveContent(PharData $archive, string $entryPath): string
    {
        if (!isset($archive[$entryPath])) {
            throw new InvalidArgumentException('Le classeur Excel est incomplet.');
        }
        $content = $archive[$entryPath]->getContent();
        if (strlen($content) > self::MAX_UNCOMPRESSED_SIZE) {
            throw new InvalidArgumentException('Un composant du classeur Excel dépasse la taille autorisée.');
        }
        return $content;
    }

    private function parseXml(string $content): \SimpleXMLElement
    {
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
        if ($xml === false) {
            throw new InvalidArgumentException('Le classeur Excel contient un document XML invalide.');
        }
        return $xml;
    }

    /** @return array<int,string> */
    private function readSharedStrings(PharData $archive): array
    {
        if (!isset($archive['xl/sharedStrings.xml'])) return [];
        $shared = $this->parseXml($this->archiveContent($archive, 'xl/sharedStrings.xml'));
        $shared->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $shared->xpath('//m:si');
        $result = [];
        if (is_array($items)) {
            foreach ($items as $item) {
                $item->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $textNodes = $item->xpath('.//m:t');
                $text = '';
                if (is_array($textNodes)) foreach ($textNodes as $textNode) $text .= (string) $textNode;
                $result[] = $text;
            }
        }
        return $result;
    }

    private function normalizeSheetPath(string $target): string
    {
        $path = ltrim(str_replace('\\', '/', $target), '/');
        if (strpos($path, 'xl/') !== 0) $path = 'xl/' . $path;
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') continue;
            if ($part === '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }
        return implode('/', $parts);
    }

    private function columnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = ($number * 26) + ord($letter) - ord('A') + 1;
        }
        return $number;
    }
}
