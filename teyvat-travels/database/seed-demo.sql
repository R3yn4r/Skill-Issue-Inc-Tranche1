USE teyvat_travels;

INSERT INTO users_admins (username, email, role, password_hash)
VALUES ('director', 'skillissueincteyvat@gmail.com', 'Director',
 '$2y$10$cbRP3qVk0rwZwIdoXYBgUOpHIp0A5YYtDsTPr1DAPzL.fl8AuNOU2')
ON DUPLICATE KEY UPDATE
 username = VALUES(username),
 email = VALUES(email),
 role = 'Director',
 password_hash = VALUES(password_hash);

INSERT INTO customers (full_name, email, contact_number, password_hash)
VALUES ('Demo Traveller', 'customer@teyvat.test', '+15550000000',
 '$2y$10$v.xtPLedsUA/4Re3YBq0reBJ0W2YducdpEoZz3lPM/baohrKcEoxi')
ON DUPLICATE KEY UPDATE
 full_name = VALUES(full_name),
 contact_number = VALUES(contact_number),
 password_hash = VALUES(password_hash);
