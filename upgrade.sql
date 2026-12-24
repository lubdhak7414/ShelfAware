-- Run once on a database created from an earlier database.sql.
ALTER TABLE hold MODIFY Status ENUM('waiting','ready','cancelled','fulfilled') NOT NULL DEFAULT 'waiting';
