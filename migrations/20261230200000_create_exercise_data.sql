CREATE TABLE IF NOT EXISTS exercice_donnee (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exercice_id INTEGER NOT NULL,
    rubrique_id INTEGER NOT NULL,
    montant NUMERIC NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_exercice_donnee_exercice_rubrique UNIQUE (exercice_id, rubrique_id),
    CONSTRAINT fk_exercice_donnee_exercice FOREIGN KEY (exercice_id)
        REFERENCES exercises (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercice_donnee_rubrique FOREIGN KEY (rubrique_id)
        REFERENCES financial_data_requirements (id)
);

CREATE INDEX IF NOT EXISTS exercice_donnee_exercice_index ON exercice_donnee (exercice_id);
