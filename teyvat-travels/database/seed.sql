-- A known local-grading Director lets this seed run before seed-demo.sql.
INSERT INTO users_admins (username, email, role, password_hash)
VALUES ('director', 'skillissueincteyvat@gmail.com', 'Director',
 '$2y$10$cbRP3qVk0rwZwIdoXYBgUOpHIp0A5YYtDsTPr1DAPzL.fl8AuNOU2')
ON DUPLICATE KEY UPDATE
 username = VALUES(username),
 email = VALUES(email),
 role = VALUES(role),
 password_hash = VALUES(password_hash);

INSERT INTO tour_packages
  (package_code, created_by, nation, package_name, description, featured_stops,
   duration_days, duration_nights, base_price, max_group_size, status)
SELECT packages.package_code, creator.admin_id, packages.nation, packages.package_name,
       packages.description, packages.featured_stops, packages.duration_days,
       packages.duration_nights, packages.base_price, packages.max_group_size, 'Active'
FROM (
  SELECT 'MOND-01' AS package_code, 'Mondstadt' AS nation,
         'The City of Freedom Expedition' AS package_name,
         'Experience the romantic charm of windmills, rolling green hills, and historic stone architecture. Perfect for travelers looking for a relaxing nature getaway.' AS description,
         'Cider Lake; Windrise; the grand Cathedral of Mondstadt' AS featured_stops,
         3 AS duration_days, 2 AS duration_nights, 12500.00 AS base_price, 12 AS max_group_size
  UNION ALL SELECT 'LIYU-02', 'Liyue', 'The Harbor of Stone and Commerce',
         'A bustling port city tour blending breathtaking mountain ranges, ancient folklore, and world-class culinary adventures.',
         'Liyue Harbor; Mt. Aocang; Wangshu Inn', 4, 3, 15000.00, 16
  UNION ALL SELECT 'INAZ-03', 'Inazuma', 'The Realm of Eternal Thunder',
         'Discover a culturally rich archipelago featuring striking purple foliage, traditional shrines, and serene coastal views.',
         'Narukami Island Grand Shrine; Ritou Trading Port; Tenshukaku', 4, 3, 18000.00, 12
  UNION ALL SELECT 'SUME-04', 'Sumeru', 'The City of Wisdom & Rainforest Retreat',
         'A dual-environment journey taking you from the majestic halls of learning to the dense, mystical canopies of the rainforest.',
         'Sumeru City Academy; Gandharva Ville; Caravan Ribat', 3, 3, 14000.00, 10
  UNION ALL SELECT 'FONT-05', 'Fontaine', 'The Capital of Justice, Steam, and Aquanics',
         'Step into a picturesque hub of art, fashion, and advanced clockwork engineering surrounded by pristine waters.',
         'Court of Fontaine; Opera Epiclese; Lucine Fountain', 5, 4, 20000.00, 12
  UNION ALL SELECT 'NATL-06', 'Natlan', 'The Land of Ash, Hot Springs, and Valor',
         'An energetic adventure featuring dramatic volcanic landscapes, therapeutic thermal springs, and vibrant tribal festivals.',
         'Tepecac Stadium; Children of the Echoes Canyon; People of the Springs basin', 4, 3, 16500.00, 14
  UNION ALL SELECT 'SNEZ-07', 'Snezhnaya', 'The Eternal White Tundra',
         'A majestic winter expedition exploring frosted architectural marvels, grand palaces, and cozy alpine chalets under the aurora.',
         'Zapolyarny Palace outskirts; Frost-bound Valleys; Glacial Outposts', 5, 4, 22000.00, 10
) AS packages
CROSS JOIN (
  SELECT admin_id FROM users_admins WHERE username = 'director' LIMIT 1
) AS creator
WHERE 1 = 1
ON DUPLICATE KEY UPDATE
  created_by = VALUES(created_by),
  nation = VALUES(nation),
  package_name = VALUES(package_name),
  description = VALUES(description),
  featured_stops = VALUES(featured_stops),
  duration_days = VALUES(duration_days),
  duration_nights = VALUES(duration_nights),
  base_price = VALUES(base_price),
  max_group_size = VALUES(max_group_size),
  status = VALUES(status);

INSERT INTO departures (package_id, departure_date, total_slots, status)
SELECT p.package_id, samples.departure_date, p.max_group_size, 'Open'
FROM (
  SELECT 'MOND-01' AS package_code, '2027-01-15' AS departure_date
  UNION ALL SELECT 'MOND-01', '2027-02-19'
  UNION ALL SELECT 'LIYU-02', '2027-01-22'
  UNION ALL SELECT 'LIYU-02', '2027-02-26'
  UNION ALL SELECT 'INAZ-03', '2027-01-29'
  UNION ALL SELECT 'INAZ-03', '2027-03-05'
  UNION ALL SELECT 'SUME-04', '2027-02-05'
  UNION ALL SELECT 'SUME-04', '2027-03-12'
  UNION ALL SELECT 'FONT-05', '2027-02-12'
  UNION ALL SELECT 'FONT-05', '2027-03-19'
  UNION ALL SELECT 'NATL-06', '2027-02-19'
  UNION ALL SELECT 'NATL-06', '2027-03-26'
  UNION ALL SELECT 'SNEZ-07', '2027-02-26'
  UNION ALL SELECT 'SNEZ-07', '2027-04-02'
) AS samples
JOIN tour_packages p ON p.package_code = samples.package_code
WHERE NOT EXISTS (
  SELECT 1 FROM departures d
  WHERE d.package_id = p.package_id AND d.departure_date = samples.departure_date
);
