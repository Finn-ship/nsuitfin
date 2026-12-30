<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use PharData;
use RuntimeException;
use Throwable;

final class ExerciseTemplateService
{
    private const HEADERS = ['code_rubrique', 'libelle', 'nom_entite', 'code_exercice', 'montant'];

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return array<int,array{code:string,libelle:string,entity_name:string,exercise_code:string}> */
    public function rows(int $exerciseId, int $entityId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT fdr.code, fdr.libelle, entities.name AS entity_name, exercises.code AS exercise_code '
            . 'FROM exercises '
            . 'INNER JOIN entities ON entities.id = exercises.entity_id '
            . 'INNER JOIN exercice_analyse_option eao ON eao.exercice_id = exercises.id AND eao.requis = 1 '
            . 'INNER JOIN analyse_financial_data afd ON afd.analyse_option_id = eao.analyse_option_id '
            . 'INNER JOIN financial_data_requirements fdr ON fdr.id = afd.financial_data_requirements_id '
            . 'WHERE exercises.id = ? AND exercises.entity_id = ? '
            . 'ORDER BY fdr.type_etat, fdr.code',
            [$exerciseId, $entityId]
        );
        $result = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if ($data !== []) {
                $result[] = [
                    'code' => (string) $data['code'],
                    'libelle' => (string) $data['libelle'],
                    'entity_name' => (string) $data['entity_name'],
                    'exercise_code' => (string) $data['exercise_code'],
                ];
            }
        }
        return $result;
    }

    /** @param array<int,array{code:string,libelle:string,entity_name:string,exercise_code:string}> $rows */
    public function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Impossible de créer le fichier CSV.');
        }
        try {
            fputcsv($stream, self::HEADERS, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($stream, [$row['code'], $row['libelle'], $row['entity_name'], $row['exercise_code'], ''], ',', '"', '');
            }
            rewind($stream);
            $contents = stream_get_contents($stream);
            if ($contents === false) {
                throw new RuntimeException('Impossible de lire le fichier CSV généré.');
            }
            return "\xEF\xBB\xBF" . $contents;
        } finally {
            fclose($stream);
        }
    }

    /** @param array<int,array{code:string,libelle:string,entity_name:string,exercise_code:string}> $rows */
    public function xlsx(array $rows): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nsuitfin-template-' . uniqid('', true) . '.zip';
        try {
            $archive = new PharData($path);
            $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>');
            $archive->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>');
            $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Données" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>');
            $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            $allRows = [self::HEADERS];
            foreach ($rows as $row) {
                $allRows[] = [$row['code'], $row['libelle'], $row['entity_name'], $row['exercise_code'], ''];
            }
            foreach ($allRows as $rowIndex => $row) {
                $excelRow = $rowIndex + 1;
                $sheet .= '<row r="' . $excelRow . '">';
                foreach ($row as $columnIndex => $value) {
                    $reference = chr(ord('A') + $columnIndex) . $excelRow;
                    $sheet .= '<c r="' . $reference . '" t="inlineStr"><is><t xml:space="preserve">'
                        . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                        . '</t></is></c>';
                }
                $sheet .= '</row>';
            }
            $sheet .= '</sheetData></worksheet>';
            $archive->addFromString('xl/worksheets/sheet1.xml', $sheet);
            unset($archive);
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new RuntimeException('Impossible de lire le classeur Excel généré.');
            }
            return $contents;
        } catch (Throwable $exception) {
            throw new RuntimeException('Impossible de générer le classeur Excel.', 0, $exception);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
