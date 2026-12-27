DROP TABLE courier_documents;
ALTER TABLE couriers
  DROP FOREIGN KEY fk_courier_reviewer,
  DROP KEY uq_courier_document, DROP KEY idx_courier_status,
  DROP document, DROP birth_date, DROP plate, DROP license_number, DROP license_expires_on, DROP pix_key,
  DROP applied_at, DROP reviewed_at, DROP reviewed_by, DROP review_note;
DROP TABLE api_tokens;
