CREATE TABLE IF NOT EXISTS exercises (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entity_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(64) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exercises_entity_code (entity_id, code),
    INDEX exercises_entity_index (entity_id),
    CONSTRAINT fk_exercises_entity FOREIGN KEY (entity_id) REFERENCES entities (id) ON DELETE CASCADE
);
