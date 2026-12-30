CREATE TABLE IF NOT EXISTS exercice_analyse_option (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    exercice_id BIGINT UNSIGNED NOT NULL,
    analyse_option_id INT UNSIGNED NOT NULL,
    requis TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_exercice_analyse_option (exercice_id, analyse_option_id),
    INDEX exercice_analyse_option_exercice_index (exercice_id),
    CONSTRAINT fk_exercice_analyse_option_exercice FOREIGN KEY (exercice_id)
        REFERENCES exercises (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercice_analyse_option_analyse FOREIGN KEY (analyse_option_id)
        REFERENCES analyse_option (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
