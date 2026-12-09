USE teyvat_travels;

INSERT INTO users (role, full_name, email, phone, password_hash) VALUES
  ('admin', 'Teyvat Travels Admin', 'admin@teyvattravels.local', NULL,
   '$2y$10$6/DkGbMo/onQYcEbRVqiu.sh4By7ncgM9itubHYwGktP3Y5eLvg5C'),
  ('customer', 'Test Traveller', 'traveller@example.com', '+639171234567',
   '$2y$10$gxVLqkq.5uDwNZpoALGbFO/zKVxtEgbLrkgNVBh9I4B6dU4XT8cEy')
ON DUPLICATE KEY UPDATE
  full_name = VALUES(full_name),
  phone = VALUES(phone),
  password_hash = VALUES(password_hash);

INSERT INTO packages
  (code, nation, name, description, stops, days, nights, base_price,
   max_group, image, image_alt, accent, nation_link, badge, status)
VALUES
  ('MOND-01', 'Mondstadt', 'The City of Freedom Expedition',
   'Experience the romantic charm of windmills, rolling green hills, and historic stone architecture. Perfect for travelers looking for a relaxing nature getaway.',
   JSON_ARRAY('Cider Lake', 'Windrise', 'the grand Cathedral of Mondstadt'),
   3, 2, 12500.00, 12, 'assets/img/mondstadt.webp',
   'The green highlands and clear blue skies of Mondstadt', '#82d7bd',
   'html/nation-html/mondstadt.html', 'Most popular', 'Active'),
  ('LIYU-02', 'Liyue', 'The Harbor of Stone and Commerce',
   'A bustling port city tour blending breathtaking mountain ranges, ancient folklore, and world-class culinary adventures.',
   JSON_ARRAY('Liyue Harbor', 'Mt. Aocang', 'Wangshu Inn'),
   4, 3, 15000.00, 16, 'assets/img/liyue.jpeg',
   'Warm sunset over the rocky peaks and valleys of Liyue', '#e7bd69',
   'html/nation-html/liyue.html', 'Harbor & heritage', 'Active'),
  ('INAZ-03', 'Inazuma', 'The Realm of Eternal Thunder',
   'Discover a culturally rich archipelago featuring striking purple foliage, traditional shrines, and serene coastal views.',
   JSON_ARRAY('Narukami Island Grand Shrine', 'Ritou Trading Port', 'Tenshukaku'),
   4, 3, 18000.00, 12, 'assets/img/inazuma.webp',
   'Inazuma''s island architecture framed by glowing cherry blossoms', '#c59bed',
   'html/nation-html/inazuma.html', 'Island escape', 'Active'),
  ('SUME-04', 'Sumeru', 'The City of Wisdom & Rainforest Retreat',
   'A dual-environment journey taking you from the majestic halls of learning to the dense, mystical canopies of the rainforest.',
   JSON_ARRAY('Sumeru City Academy', 'Gandharva Ville', 'Caravan Ribat'),
   3, 3, 14000.00, 10, 'assets/img/sumeru.webp',
   'A great tree rises above Sumeru''s green hills and waterfalls', '#a6d46c',
   'html/nation-html/sumeru.html', 'Rainforest retreat', 'Active'),
  ('FONT-05', 'Fontaine', 'The Capital of Justice, Steam, and Aquanics',
   'Step into a picturesque hub of art, fashion, and advanced clockwork engineering surrounded by pristine waters.',
   JSON_ARRAY('Court of Fontaine', 'Opera Epiclese', 'Lucine Fountain'),
   5, 4, 20000.00, 12, 'assets/img/fontaine.webp',
   'The luminous towers and blue waters of Fontaine', '#7ed9e7',
   'html/nation-html/fontaine.html', 'Arts & innovation', 'Active'),
  ('NATL-06', 'Natlan', 'The Land of Ash, Hot Springs, and Valor',
   'An energetic adventure featuring dramatic volcanic landscapes, therapeutic thermal springs, and vibrant tribal festivals.',
   JSON_ARRAY('Tepecac Stadium', 'Children of the Echoes Canyon', 'People of the Springs basin'),
   4, 3, 16500.00, 14, 'assets/img/natlan.webp',
   'Natlan''s sunlit volcanic plains and distant mesas', '#ff936d',
   'html/nation-html/natlan.html', 'Volcanic adventure', 'Active'),
  ('SNEZ-07', 'Snezhnaya', 'The Eternal White Tundra',
   'A majestic winter expedition exploring frosted architectural marvels, grand palaces, and cozy alpine chalets under the aurora.',
   JSON_ARRAY('Zapolyarny Palace outskirts', 'Frost-bound Valleys', 'Glacial Outposts'),
   5, 4, 22000.00, 10, 'assets/img/snezhnaya.webp',
   'A frozen Snezhnaya skyline beneath a deep blue, starry sky', '#a6ddf3',
   'html/nation-html/snezhnaya.html', 'Winter expedition', 'Active')
ON DUPLICATE KEY UPDATE
  nation = VALUES(nation),
  name = VALUES(name),
  description = VALUES(description),
  stops = VALUES(stops),
  days = VALUES(days),
  nights = VALUES(nights),
  base_price = VALUES(base_price),
  max_group = VALUES(max_group),
  image = VALUES(image),
  image_alt = VALUES(image_alt),
  accent = VALUES(accent),
  nation_link = VALUES(nation_link),
  badge = VALUES(badge),
  status = VALUES(status);

INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-01-15', max_group, FALSE FROM packages WHERE code = 'MOND-01'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-19', max_group, FALSE FROM packages WHERE code = 'MOND-01'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-01-22', max_group, FALSE FROM packages WHERE code = 'LIYU-02'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-26', max_group, FALSE FROM packages WHERE code = 'LIYU-02'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-01-29', max_group, FALSE FROM packages WHERE code = 'INAZ-03'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-03-05', max_group, FALSE FROM packages WHERE code = 'INAZ-03'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-05', max_group, FALSE FROM packages WHERE code = 'SUME-04'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-03-12', max_group, FALSE FROM packages WHERE code = 'SUME-04'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-12', max_group, FALSE FROM packages WHERE code = 'FONT-05'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-03-19', max_group, FALSE FROM packages WHERE code = 'FONT-05'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-19', max_group, FALSE FROM packages WHERE code = 'NATL-06'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-03-26', max_group, FALSE FROM packages WHERE code = 'NATL-06'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-02-26', max_group, FALSE FROM packages WHERE code = 'SNEZ-07'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
INSERT INTO departures (package_id, travel_date, capacity, is_unavailable)
SELECT id, '2027-04-02', max_group, FALSE FROM packages WHERE code = 'SNEZ-07'
ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), is_unavailable = VALUES(is_unavailable);
