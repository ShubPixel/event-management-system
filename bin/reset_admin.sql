USE event_management;

-- Optional recovery for the default administrator AFTER importing database.sql or upgrade.sql.
-- Use only when you deliberately want to reset this account's password.
-- Existing accounts with a different roll number are left unchanged.
UPDATE users
SET password = '$2y$12$xHC/FJDg1GaJKABIn9JzZeiASL06haxfjxw8cuQoeqQ8z27xumVLG'
WHERE roll_number = 'ADMIN001' AND role = 'admin';

-- Create a missing demo admin only if neither its roll number nor email belongs to anyone.
INSERT INTO users (name, roll_number, college, email, password, role)
SELECT 'System Administrator', 'ADMIN001', 'Demo College', 'admin@ems.test',
       '$2y$12$xHC/FJDg1GaJKABIn9JzZeiASL06haxfjxw8cuQoeqQ8z27xumVLG', 'admin'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE roll_number = 'ADMIN001' OR email = 'admin@ems.test');

-- Roll number: ADMIN001 | Password: Admin@123
-- If this returns no row, another account owns the demo roll number or email.
-- Do not change that account's role; sign in with another administrator instead.
SELECT name, roll_number, email FROM users WHERE roll_number = 'ADMIN001' AND role = 'admin';
