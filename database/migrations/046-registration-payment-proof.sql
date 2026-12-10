CREATE TABLE admission_registration_proofs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT UNSIGNED NOT NULL,
    payment_signature CHAR(64) NOT NULL,
    evidence_mime VARCHAR(40) NOT NULL,
    evidence_blob MEDIUMBLOB NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_registration_proof (application_id, payment_signature, id),
    FOREIGN KEY (application_id) REFERENCES admission_applications(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
