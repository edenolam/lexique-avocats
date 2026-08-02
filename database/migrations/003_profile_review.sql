ALTER TABLE lawyers ADD COLUMN rejection_reason TEXT;
CREATE INDEX idx_lawyers_status ON lawyers(status);
CREATE INDEX idx_lawyer_specialties_specialty ON lawyer_specialties(specialty_id, lawyer_id);
