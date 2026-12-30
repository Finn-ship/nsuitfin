CREATE TABLE IF NOT EXISTS entities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    sector VARCHAR(120) NOT NULL,
    legal_form VARCHAR(120) NOT NULL,
    address TEXT NOT NULL,
    country CHAR(2) NOT NULL,
    nif VARCHAR(64) NULL,
    stat VARCHAR(64) NULL,
    rcs VARCHAR(64) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'MGA',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX entities_user_organization_index (user_id, organization_id),
    CONSTRAINT fk_entities_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_entities_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE
);
