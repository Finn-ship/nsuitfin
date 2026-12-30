CREATE TABLE IF NOT EXISTS exercice_donnee (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    exercice_id BIGINT UNSIGNED NOT NULL,
    rubrique_id INT UNSIGNED NOT NULL,
    montant DECIMAL(20, 4) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exercice_donnee_exercice_rubrique (exercice_id, rubrique_id),
    INDEX exercice_donnee_exercice_index (exercice_id),
    CONSTRAINT fk_exercice_donnee_exercice FOREIGN KEY (exercice_id)
        REFERENCES exercises (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercice_donnee_rubrique FOREIGN KEY (rubrique_id)
        REFERENCES financial_data_requirements (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
