-- 064_add_evidence_to_complaints.sql
-- A complaint can carry one file that backs it up: a photo or a PDF.
--
--   evidence_url  Path under backend/storage/, as Upload::store() returns it.
--                 NULL = nothing attached. Only the complainant and the admins
--                 can open it, through the API.

ALTER TABLE complaints
    ADD COLUMN evidence_url VARCHAR(255) NULL DEFAULT NULL AFTER details;
