CREATE TABLE class_fee_structures LIKE monthly_fee_rates;
ALTER TABLE class_fee_structures ADD COLUMN period DATE NOT NULL, DROP PRIMARY KEY, ADD PRIMARY KEY (academic_year_id,period,class_id), ADD FOREIGN KEY (academic_year_id) REFERENCES academic_years(id), ADD FOREIGN KEY (class_id) REFERENCES classes(id);
CREATE TABLE section_fee_structures LIKE section_fee_rates;
ALTER TABLE section_fee_structures ADD COLUMN period DATE NOT NULL, DROP PRIMARY KEY, ADD PRIMARY KEY (academic_year_id,period,section_id), ADD FOREIGN KEY (academic_year_id) REFERENCES academic_years(id), ADD FOREIGN KEY (section_id) REFERENCES sections(id);
INSERT INTO class_fee_structures SELECT r.*,CAST(DATE_FORMAT(CURRENT_DATE(),'%Y-%m-01') AS DATE) FROM monthly_fee_rates r;
INSERT INTO section_fee_structures SELECT r.*,CAST(DATE_FORMAT(CURRENT_DATE(),'%Y-%m-01') AS DATE) FROM section_fee_rates r;
