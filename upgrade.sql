-- Run once on a database created from an earlier database.sql.
-- One fine per loan. This runs first: if it fails, nothing else has changed.
-- List loans with several fines, settle them by hand, then run this file again:
--   SELECT Loan_id, COUNT(*) FROM fine GROUP BY Loan_id HAVING COUNT(*) > 1;
ALTER TABLE fine ADD UNIQUE KEY uq_fine_loan (Loan_id);

ALTER TABLE hold MODIFY Status ENUM('waiting','ready','cancelled','fulfilled') NOT NULL DEFAULT 'waiting';

-- One review per member and book: keeps each member's latest review.
DELETE r FROM review r JOIN review newer
    ON newer.Book_id = r.Book_id AND newer.Member_id = r.Member_id AND newer.Review_id > r.Review_id;
ALTER TABLE review ADD UNIQUE KEY uq_review_member_book (Book_id, Member_id);
