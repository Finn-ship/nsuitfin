CREATE TABLE IF NOT EXISTS code_jeton (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    nbr_jeton INT NOT NULL,
    consomme TINYINT UNSIGNED NOT NULL DEFAULT 0,
    date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT code_jeton_nbr_jeton_check CHECK (nbr_jeton > 0),
    CONSTRAINT code_jeton_consomme_check CHECK (consomme IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jeton_conso_exercice (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nbr_exercice INT NOT NULL UNIQUE,
    nbr_jeton INT NOT NULL,
    CONSTRAINT jeton_conso_exercice_nbr_exercice_check CHECK (nbr_exercice >= 2),
    CONSTRAINT jeton_conso_exercice_nbr_jeton_check CHECK (nbr_jeton > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_code (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    code_jeton_id BIGINT UNSIGNED NOT NULL,
    nbr_jeton_acquis INT NOT NULL,
    date_utilisation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY user_code_code_jeton_unique (code_jeton_id),
    INDEX user_code_user_id_index (user_id),
    CONSTRAINT user_code_nbr_jeton_acquis_check CHECK (nbr_jeton_acquis > 0),
    CONSTRAINT fk_user_code_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_code_code_jeton FOREIGN KEY (code_jeton_id)
        REFERENCES code_jeton (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_jeton_conso (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    nbr_exercice INT NOT NULL,
    nbr_jeton_consomme INT NOT NULL,
    date_conso TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX user_jeton_conso_user_date_index (user_id, date_conso),
    CONSTRAINT user_jeton_conso_nbr_exercice_check CHECK (nbr_exercice >= 2),
    CONSTRAINT user_jeton_conso_nbr_jeton_check CHECK (nbr_jeton_consomme > 0),
    CONSTRAINT fk_user_jeton_conso_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_jeton (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    jeton_disponible INT NOT NULL DEFAULT 0,
    date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT user_jeton_disponible_check CHECK (jeton_disponible >= 0),
    CONSTRAINT fk_user_jeton_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO user_jeton (user_id, jeton_disponible)
SELECT users.id, 0
FROM users
WHERE NOT EXISTS (
    SELECT 1 FROM user_jeton WHERE user_jeton.user_id = users.id
);
