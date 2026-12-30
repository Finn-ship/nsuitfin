CREATE TABLE IF NOT EXISTS exercice_analyse_option (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exercice_id INTEGER NOT NULL,
    analyse_option_id INTEGER NOT NULL,
    requis INTEGER NOT NULL DEFAULT 0 CHECK (requis IN (0, 1)),
    CONSTRAINT uq_exercice_analyse_option UNIQUE (exercice_id, analyse_option_id),
    CONSTRAINT fk_exercice_analyse_option_exercice FOREIGN KEY (exercice_id)
        REFERENCES exercises (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercice_analyse_option_analyse FOREIGN KEY (analyse_option_id)
        REFERENCES analyse_option (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS exercice_analyse_option_exercice_index
    ON exercice_analyse_option (exercice_id);
