CREATE TABLE IF NOT EXISTS analyse_option (
    id INT UNSIGNED NOT NULL PRIMARY KEY,
    libelle VARCHAR(64) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS analyse_financial_data (
    id INT UNSIGNED NOT NULL PRIMARY KEY,
    analyse_option_id INT UNSIGNED NOT NULL,
    financial_data_requirements_id INT UNSIGNED NOT NULL,
    UNIQUE KEY uq_analyse_financial_data_option_requirement (analyse_option_id, financial_data_requirements_id),
    CONSTRAINT fk_analyse_financial_data_option FOREIGN KEY (analyse_option_id)
        REFERENCES analyse_option (id) ON DELETE CASCADE,
    CONSTRAINT fk_analyse_financial_data_requirement FOREIGN KEY (financial_data_requirements_id)
        REFERENCES financial_data_requirements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO financial_data_requirements (id, code, libelle, libelle_moteur, type_etat) VALUES
    (28, 'B15', 'Placements à court terme', 'Short Term Investments', 'bilan'),
    (29, 'B16', 'Immobilisations corporelles nettes', 'Property, Plant and Equipment', 'bilan'),
    (30, 'B17', 'Dettes financières à court terme', 'Short Term Debt', 'bilan'),
    (31, 'B18', 'Dettes financières totales', 'Total Debt', 'bilan'),
    (32, 'B19', 'Dette nette', 'Net Debt', 'bilan'),
    (33, 'B20', 'Capitaux propres part du groupe', 'Total Shareholder Equity', 'bilan'),
    (34, 'R10', 'Frais commerciaux et administratifs', 'Selling, General and Administrative Expenses', 'resultat'),
    (35, 'R11', 'Impôt sur les bénéfices', 'Income Tax Expense', 'resultat'),
    (36, 'F5', 'Investissements corporels (CAPEX)', 'Capital Expenditure', 'flux_tresorerie'),
    (37, 'F6', 'Dotations aux amortissements', 'Depreciation and Amortization', 'flux_tresorerie'),
    (38, 'F7', 'Flux de trésorerie libre', 'Free Cash Flow', 'flux_tresorerie');

INSERT IGNORE INTO analyse_option (id, libelle) VALUES
    (1, 'rentabilite'),
    (2, 'liquidite'),
    (3, 'efficacite'),
    (4, 'endettement');

INSERT IGNORE INTO analyse_financial_data (id, analyse_option_id, financial_data_requirements_id) VALUES
    (1, 1, 1), (2, 1, 8), (3, 1, 11), (4, 1, 15),
    (5, 1, 16), (6, 1, 20), (7, 1, 22), (8, 1, 23),
    (9, 1, 31), (10, 1, 33), (11, 1, 35), (12, 1, 37),
    (13, 2, 2), (14, 2, 3), (15, 2, 4), (16, 2, 8),
    (17, 2, 15), (18, 2, 16), (19, 2, 18), (20, 2, 23),
    (21, 2, 24), (22, 2, 28), (23, 2, 30), (24, 2, 37),
    (25, 2, 38),
    (26, 3, 1), (27, 3, 2), (28, 3, 4), (29, 3, 5),
    (30, 3, 8), (31, 3, 9), (32, 3, 15), (33, 3, 16),
    (34, 3, 18), (35, 3, 29), (36, 3, 34), (37, 3, 36),
    (38, 3, 37),
    (39, 4, 1), (40, 4, 11), (41, 4, 20), (42, 4, 21),
    (43, 4, 24), (44, 4, 30), (45, 4, 31), (46, 4, 32),
    (47, 4, 37);
