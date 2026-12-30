<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\ExerciseImportService;
use flight\database\SimplePdo;
use InvalidArgumentException;
use PharData;
use PHPUnit\Framework\TestCase;

final class ExerciseImportServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var ExerciseImportService */
    private $service;

    /** @var array<int,string> */
    private $tempFiles = [];

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE exercises (id INTEGER PRIMARY KEY, entity_id INTEGER NOT NULL, code TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE financial_data_requirements (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE)');
        $this->db->exec('CREATE TABLE exercice_donnee (id INTEGER PRIMARY KEY AUTOINCREMENT, exercice_id INTEGER NOT NULL, rubrique_id INTEGER NOT NULL, montant NUMERIC NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE (exercice_id, rubrique_id))');
        $this->db->exec('INSERT INTO entities (id, name) VALUES (10, "Entreprise Exemple")');
        $this->db->exec('INSERT INTO exercises (id, entity_id, code) VALUES (20, 10, "EX2026")');
        $this->db->exec('INSERT INTO financial_data_requirements (id, code) VALUES (30, "B1"), (31, "R2")');
        $this->service = new ExerciseImportService($this->db);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) unlink($path);
        }
    }

    public function testImportsValidCsvRowsAndUpdatesExistingRubricAmounts(): void
    {
        $path = $this->csvFile(
            "\xEF\xBB\xBFcode_rubrique;libelle;nom_entite;code_exercice;montant\n"
            . 'B1;Total actif;Entreprise Exemple;EX2026;1250,50' . "\n"
            . 'R2;Cout ventes;Entreprise Exemple;EX2026;-20.25' . "\n"
        );

        $this->assertSame(2, $this->service->importFile($path, 'csv', 20, 10));
        $this->assertSame(1250.5, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE exercice_id = 20 AND rubrique_id = 30'));
        $this->assertSame(-20.25, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE exercice_id = 20 AND rubrique_id = 31'));

        $updatedPath = $this->csvFile("code_rubrique,libelle,nom_entite,code_exercice,montant\nB1,Total actif,Entreprise Exemple,EX2026,900\n");
        $this->assertSame(1, $this->service->importFile($updatedPath, 'csv', 20, 10));
        $this->assertSame(900.0, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE exercice_id = 20 AND rubrique_id = 30'));
        $this->assertSame(2, (int) $this->db->fetchField('SELECT COUNT(*) FROM exercice_donnee'));
    }

    public function testValidatesEveryRowBeforeWritingAnyData(): void
    {
        $path = $this->csvFile(
            "code_rubrique,libelle,nom_entite,code_exercice,montant\n"
            . "B1,Total actif,Entreprise Exemple,EX2026,100\n"
            . "R2,Cout ventes,Autre entreprise,EX2026,50\n"
        );

        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service->importFile($path, 'csv', 20, 10);
        } finally {
            $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM exercice_donnee'));
        }
    }

    public function testRejectsBlankRowsDuplicateRubricsUnknownCodesAndWrongExercise(): void
    {
        $cases = [
            "code_rubrique,libelle,nom_entite,code_exercice,montant\n\n",
            "code_rubrique,libelle,nom_entite,code_exercice,montant\nB1,Total,Entreprise Exemple,EX2026,1\nB1,Total,Entreprise Exemple,EX2026,2\n",
            "code_rubrique,libelle,nom_entite,code_exercice,montant\nUNKNOWN,Total,Entreprise Exemple,EX2026,1\n",
            "code_rubrique,libelle,nom_entite,code_exercice,montant\nB1,Total,Entreprise Exemple,EX2025,1\n",
        ];
        foreach ($cases as $csv) {
            try {
                $this->service->importFile($this->csvFile($csv), 'csv', 20, 10);
                $this->fail('Expected a validation error.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM exercice_donnee'));
            }
        }
    }

    public function testImportsXlsxWorkbookUsingSharedAndInlineStrings(): void
    {
        $path = $this->xlsxFile();
        $this->assertSame(1, $this->service->importFile($path, 'xlsx', 20, 10));
        $this->assertSame(75.5, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE exercice_id = 20 AND rubrique_id = 30'));
    }

    private function csvFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nsuitfin-csv-');
        if ($path === false) $this->fail('Could not create CSV test file.');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;
        return $path;
    }

    private function xlsxFile(): string
    {
        $path = sys_get_temp_dir() . '/nsuitfin-xlsx-' . uniqid('', true) . '.zip';
        $archive = new PharData($path);
        $archive->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Feuille1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $archive->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $archive->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>code_rubrique</t></si><si><t>libelle</t></si><si><t>nom_entite</t></si><si><t>code_exercice</t></si><si><t>montant</t></si><si><t>B1</t></si><si><t>Total actif</t></si><si><t>Entreprise Exemple</t></si><si><t>EX2026</t></si></sst>');
        $archive->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c></row><row r="2"><c r="A2" t="s"><v>5</v></c><c r="B2" t="s"><v>6</v></c><c r="C2" t="s"><v>7</v></c><c r="D2" t="s"><v>8</v></c><c r="E2"><v>75.5</v></c></row></sheetData></worksheet>');
        unset($archive);
        $this->tempFiles[] = $path;
        return $path;
    }
}
