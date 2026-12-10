-- SCCMS Round 2 upgrade for databases created with the Round 1 database.sql.
-- If you import the new database.sql from scratch you do NOT need this file.
USE sccms;
ALTER TABLE complaint ADD COLUMN faculty_issue ENUM('Teaching','Misbehaviour') NULL AFTER subject_staff_id;
INSERT INTO department (dept_id, dept_name) VALUES (11,'Computer Science (Academic)'),(12,'Electronics (Academic)');
INSERT INTO staff (staff_id, name, email, password_hash, role, dept_id) VALUES
 (10,'Prof. Alok Tiwari','alok@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',11),
 (11,'Dr. Pooja Menon','pooja@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',11),
 (12,'Prof. S. Khan','khan@example.edu','$2y$10$MMIgNAx3QhNsWAShFEsUgeVmi/OrmGW20AQXNb7yzVz8jM44SkxlC','Faculty',12);
UPDATE complaint SET subject_staff_id = 10, faculty_issue = 'Teaching' WHERE complaint_id = 8 AND subject_staff_id IS NULL;
