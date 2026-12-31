CREATE TABLE IF NOT EXISTS code_jeton (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code VARCHAR(50) NOT NULL UNIQUE,
    nbr_jeton INTEGER NOT NULL CHECK (nbr_jeton > 0),
    consomme INTEGER NOT NULL DEFAULT 0 CHECK (consomme IN (0, 1)),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS jeton_conso_exercice (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nbr_exercice INTEGER NOT NULL UNIQUE CHECK (nbr_exercice >= 2),
    nbr_jeton INTEGER NOT NULL CHECK (nbr_jeton > 0)
);

CREATE TABLE IF NOT EXISTS user_code (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    code_jeton_id INTEGER NOT NULL,
    nbr_jeton_acquis INTEGER NOT NULL CHECK (nbr_jeton_acquis > 0),
    date_utilisation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT user_code_code_jeton_unique UNIQUE (code_jeton_id),
    CONSTRAINT fk_user_code_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_code_code_jeton FOREIGN KEY (code_jeton_id)
        REFERENCES code_jeton (id)
);

CREATE INDEX IF NOT EXISTS user_code_user_id_index ON user_code (user_id);

CREATE TABLE IF NOT EXISTS user_jeton_conso (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    nbr_exercice INTEGER NOT NULL CHECK (nbr_exercice >= 2),
    nbr_jeton_consomme INTEGER NOT NULL CHECK (nbr_jeton_consomme > 0),
    date_conso TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_jeton_conso_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS user_jeton_conso_user_date_index ON user_jeton_conso (user_id, date_conso);

CREATE TABLE IF NOT EXISTS user_jeton (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    jeton_disponible INTEGER NOT NULL DEFAULT 0 CHECK (jeton_disponible >= 0),
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_jeton_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
);

INSERT INTO user_jeton (user_id, jeton_disponible)
SELECT users.id, 0
FROM users
WHERE NOT EXISTS (
    SELECT 1 FROM user_jeton WHERE user_jeton.user_id = users.id
);
