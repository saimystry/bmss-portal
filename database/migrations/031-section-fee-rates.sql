CREATE TABLE IF NOT EXISTS section_fee_rates (
    academic_year_id BIGINT UNSIGNED NOT NULL,
    section_id BIGINT UNSIGNED NOT NULL,
    tuition_minor INT UNSIGNED NOT NULL DEFAULT 0,
    annual_minor INT UNSIGNED NOT NULL DEFAULT 0,
    admission_minor INT UNSIGNED NOT NULL DEFAULT 0,
    security_minor INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (academic_year_id, section_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
    FOREIGN KEY (section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
