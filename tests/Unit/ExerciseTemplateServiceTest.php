<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\ExerciseTemplateService;
use flight\database\SimplePdo;
use PharData;
use PHPUnit\Framework\TestCase;

final class ExerciseTemplateServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var ExerciseTemplateService */
    private $service;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE exercises (id INTEGER PRIMARY KEY, entity_id INTEGER NOT NULL, code TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE analyse_option (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE exercice_analyse_option (id INTEGER PRIMARY KEY, exercice_id INTEGER NOT NULL, analyse_option_id INTEGER NOT NULL, requis INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE analyse_financial_data (id INTEGER PRIMARY KEY, analyse_option_id INTEGER NOT NULL, financial_data_requirements_id INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE financial_data_requirements (id INTEGER PRIMARY KEY, code TEXT NOT NULL, libelle TEXT NOT NULL, type_etat TEXT NOT NULL)');
        $this->db->exec('INSERT INTO entities VALUES (10, "Entreprise Exemple"), (11, "Autre entité")');
        $this->db->exec('INSERT INTO exercises VALUES (20, 10, "EX2026"), (21, 11, "EX2026")');
        $this->db->exec('INSERT INTO analyse_option VALUES (1, "rentabilite"), (2, "liquidite")');
        $this->db->exec('INSERT INTO exercice_analyse_option VALUES (1, 20, 1, 1), (2, 20, 2, 1), (3, 21, 1, 1)');
        $this->db->exec('INSERT INTO analyse_financial_data VALUES (1, 1, 30), (2, 1, 31), (3, 2, 30)');
        $this->db->exec('INSERT INTO financial_data_requirements VALUES (30, "B1", "Total actif", "bilan"), (31, "R2", "Coût des ventes", "resultat")');
        $this->service = new ExerciseTemplateService($this->db);
    }

    public function testBuildsCsvFromRequiredOptionsAndDeduplicatesRubrics(): void
    {
        $rows = $this->service->rows(20, 10);
        $this->assertCount(2, $rows);
        $csv = $this->service->csv($rows);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("code_rubrique,libelle,nom_entite,code_exercice,montant", $csv);
        $this->assertStringContainsString('B1,"Total actif","Entreprise Exemple",EX2026,', $csv);
        $this->assertStringContainsString('R2,"Coût des ventes","Entreprise Exemple",EX2026,', $csv);
        $this->assertSame([], $this->service->rows(20, 11));
    }

    public function testBuildsAnXlsxWorkbookWithImportHeadersAndPreparedRows(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nsuitfin-template-test-' . uniqid('', true) . '.zip';
        file_put_contents($path, $this->service->xlsx($this->service->rows(20, 10)));
        try {
            $archive = new PharData($path);
            $this->assertTrue(isset($archive['[Content_Types].xml']));
            $sheet = $archive['xl/worksheets/sheet1.xml']->getContent();
            $this->assertStringContainsString('<t xml:space="preserve">code_rubrique</t>', $sheet);
            $this->assertStringContainsString('<t xml:space="preserve">Entreprise Exemple</t>', $sheet);
            $this->assertStringContainsString('<t xml:space="preserve">EX2026</t>', $sheet);
            $this->assertStringContainsString('r="E2"', $sheet);
            unset($archive);
        } finally {
            if (is_file($path)) unlink($path);
        }
    }
}
