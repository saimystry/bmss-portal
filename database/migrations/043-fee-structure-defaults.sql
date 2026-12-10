CREATE TABLE class_fee_defaults LIKE class_fee_structures;
ALTER TABLE class_fee_defaults ADD FOREIGN KEY (academic_year_id) REFERENCES academic_years(id), ADD FOREIGN KEY (class_id) REFERENCES classes(id);
CREATE TABLE section_fee_defaults LIKE section_fee_structures;
ALTER TABLE section_fee_defaults ADD FOREIGN KEY (academic_year_id) REFERENCES academic_years(id), ADD FOREIGN KEY (section_id) REFERENCES sections(id);
