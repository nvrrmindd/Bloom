-- Тестовые данные. Выполнять после schema.sql.
-- Даты записей считаются от сегодняшнего дня, чтобы отчёты и расписание всегда были наполнены.
USE bloom_db;
SET NAMES utf8mb4;

INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'client');

-- пароли: клиенты — bloom123, администратор — admin123 (в базе только bcrypt-хеши)
INSERT INTO users (id, role_id, first_name, last_name, email, phone, dob, password_hash) VALUES
(1, 2, 'Aigerim', 'Sadykova', 'aigerim@email.com', '+7 777 555 11 22', '2002-04-12', '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e'),
(2, 2, 'Timur',   'Akhmetov', 'timur@email.com',   '+7 777 555 33 44', NULL,         '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e'),
(3, 1, 'Admin',   '',         'admin@bloom.kz',    '',                 NULL,         '$2y$12$uTJiqo1N0M1ghYjMf4igT.NY6aQyT7ZwKi0r8JNa.vkIqiqTS6I9u'),
(4, 2, 'Dinara',  'Omarova',  'dinara@email.com',  '+7 701 222 10 10', '1998-09-03', '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e'),
(5, 2, 'Arman',   'Bekov',    'arman@email.com',   '+7 702 333 20 20', '1995-01-27', '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e');

INSERT INTO categories (id, slug, name) VALUES (1, 'hair', 'Hair'), (2, 'nails', 'Nails'), (3, 'face', 'Face');

INSERT INTO services (id, category_id, name, description, duration_min, price, image) VALUES
(1,  1, 'Women''s haircut', 'A haircut tailored to your face shape and hair type: consultation, wash, cut and styling.', 60,  8000,  'images/styling.jpg'),
(2,  1, 'Coloring',         'Full or partial coloring with professional dyes and a care treatment afterwards.',        180, 25000, 'images/hair.png'),
(3,  1, 'Styling & curls',  'Event styling: curls, waves or a smooth blow-out that holds all evening.',                45,  6000,  'images/blowdry.jpg'),
(4,  1, 'Men''s haircut',   'Classic or modern men''s cut with clipper and scissor work.',                             40,  5000,  'images/barber2.jpg'),
(5,  2, 'Manicure',         'Nail shaping, cuticle care and a coat of your favourite colour.',                         60,  7000,  'images/manicure.jpg'),
(6,  2, 'Pedicure',         'Relaxing foot care with bath, scrub and polish.',                                         75,  9000,  'images/hands.jpg'),
(7,  3, 'Facial cleansing', 'Deep cleansing facial for fresh and healthy skin.',                                       60,  12000, 'images/facial.jpg'),
(8,  3, 'Makeup',           'Day or evening makeup that suits your look.',                                             50,  10000, 'images/makeup.jpg'),
(9,  1, 'Beard trim',       'Beard shaping and hot towel finish.',                                                     30,  3500,  'images/beard.jpg'),
(10, 1, 'Hair wash & care', 'Wash, mask and scalp massage.',                                                           30,  3000,  'images/wash.jpg'),
(11, 1, 'Blow-dry',         'Quick blow-dry with round brush styling.',                                                40,  5000,  'images/brushes.jpg'),
(12, 2, 'Nail art',         'Hand-painted designs, foil and decorations.',                                             90,  11000, 'images/nail-art.jpg'),
(13, 2, 'Gel polish',       'Long-lasting gel coating with careful preparation.',                                      75,  8500,  'images/nails.jpg'),
(14, 3, 'Spa facial',       'A calming facial with massage and a moisturising mask.',                                  80,  15000, 'images/spa.jpg');

INSERT INTO service_features (service_id, feature) VALUES
(1,'Stylist consultation'), (1,'Hair wash and care'), (1,'Haircuts of any complexity'), (1,'Styling'),
(2,'Colour consultation'), (2,'Professional dyes'), (2,'Care treatment'),
(3,'Heat protection'), (3,'Long-lasting hold'),
(4,'Clipper and scissor cut'), (4,'Wash and styling'),
(5,'Nail shaping'), (5,'Cuticle care'), (5,'Colour coating'),
(6,'Foot bath'), (6,'Scrub and massage'), (6,'Polish'),
(7,'Skin analysis'), (7,'Deep cleansing'), (7,'Soothing mask'),
(8,'Skin preparation'), (8,'Professional cosmetics'),
(9,'Shaping'), (9,'Hot towel'),
(10,'Hair mask'), (10,'Scalp massage'),
(11,'Wash included'), (11,'Brush styling'),
(12,'Custom design'), (12,'Decorations'),
(13,'Base and top coat'), (13,'Lasts up to 3 weeks'),
(14,'Face massage'), (14,'Moisturising mask');

INSERT INTO masters (id, name, title, photo) VALUES
(1, 'Anna Lee',         'Stylist-colorist',            'images/model.jpg'),
(2, 'Dana Kim',         'Stylist',                     'images/wash.jpg'),
(3, 'Yerlan Seitov',    'Barber',                      'images/beard.jpg'),
(4, 'Madina Akhmetova', 'Nail artist',                 'images/nail-art.jpg'),
(5, 'Aliya Nurlan',     'Cosmetologist, makeup artist','images/spa.jpg');

INSERT INTO master_services (master_id, service_id) VALUES
(1,1), (1,2), (1,3),
(2,1), (2,3), (2,10), (2,11),
(3,4), (3,9),
(4,5), (4,6), (4,12), (4,13),
(5,7), (5,8), (5,14);

INSERT INTO booking_statuses (code, label) VALUES
('pending','Pending'), ('confirmed','Confirmed'), ('completed','Completed'), ('cancelled','Cancelled');

INSERT INTO bookings (id, user_id, service_id, master_id, booking_date, start_time, end_time, price, status) VALUES
(10211, 1, 7,  5, CURDATE() - INTERVAL 72 DAY, '16:00', '17:00', 12000, 'cancelled'),
(10212, 1, 5,  4, CURDATE() - INTERVAL 58 DAY, '12:00', '13:00', 7000,  'completed'),
(10213, 2, 4,  3, CURDATE() - INTERVAL 45 DAY, '10:00', '10:40', 5000,  'completed'),
(10214, 4, 2,  1, CURDATE() - INTERVAL 40 DAY, '10:00', '13:00', 25000, 'completed'),
(10215, 5, 9,  3, CURDATE() - INTERVAL 33 DAY, '14:00', '14:30', 3500,  'completed'),
(10216, 1, 1,  1, CURDATE() - INTERVAL 30 DAY, '14:00', '15:00', 8000,  'completed'),
(10217, 4, 7,  5, CURDATE() - INTERVAL 21 DAY, '12:00', '13:00', 12000, 'completed'),
(10218, 2, 4,  3, CURDATE() - INTERVAL 14 DAY, '16:00', '16:40', 5000,  'completed'),
(10219, 4, 13, 4, CURDATE() - INTERVAL 9 DAY,  '10:00', '11:15', 8500,  'completed'),
(10220, 5, 4,  3, CURDATE() - INTERVAL 6 DAY,  '12:00', '12:40', 5000,  'cancelled'),
(10221, 1, 14, 5, CURDATE() - INTERVAL 3 DAY,  '10:00', '11:20', 15000, 'completed'),
(10222, 2, 1,  2, CURDATE() + INTERVAL 1 DAY,  '10:00', '11:00', 8000,  'confirmed'),
(10223, 1, 5,  4, CURDATE() + INTERVAL 2 DAY,  '12:00', '13:00', 7000,  'confirmed'),
(10224, 4, 8,  5, CURDATE() + INTERVAL 3 DAY,  '14:00', '14:50', 10000, 'pending'),
(10225, 5, 11, 2, CURDATE() + INTERVAL 5 DAY,  '16:00', '16:40', 5000,  'pending'),
(10226, 1, 1,  1, CURDATE() + INTERVAL 7 DAY,  '14:00', '15:00', 8000,  'pending');

INSERT INTO booking_history (booking_id, status, changed_by, comment)
SELECT id, status, 3, 'Seed data' FROM bookings;

INSERT INTO reviews (booking_id, rating, comment) VALUES
(10212, 5, 'Very neat manicure.'),
(10213, 5, 'Great haircut.'),
(10214, 4, 'Nice colour, took a bit long.'),
(10216, 5, 'Anna is wonderful!'),
(10217, 5, 'My skin feels fresh.'),
(10218, 4, 'Good as always.'),
(10219, 3, 'Chipped after a week.');

-- клиенты для отчётов: давно не приходила (отчёт «Clients to win back») и новый клиент без записей (LEFT JOIN)
INSERT INTO users (id, role_id, first_name, last_name, email, phone, dob, password_hash) VALUES
(6, 2, 'Saule', 'Zhumabay', 'saule@email.com', '+7 705 444 30 30', '1990-06-15', '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e'),
(7, 2, 'Nurlan', 'Iskakov', 'nurlan@email.com', '', NULL, '$2y$12$JBV1GMrEtPbyuhJpkuX8cOPQ1eDMc9ATbgUcvyPi67Ryb.DmQT39e');

INSERT INTO bookings (id, user_id, service_id, master_id, booking_date, start_time, end_time, price, status) VALUES
(10227, 6, 2, 1, CURDATE() - INTERVAL 85 DAY, '11:00', '14:00', 25000, 'completed'),
(10228, 6, 6, 4, CURDATE() - INTERVAL 47 DAY, '15:00', '16:15', 9000,  'completed');

INSERT INTO booking_history (booking_id, status, changed_by, comment)
SELECT id, status, 3, 'Seed data' FROM bookings WHERE id IN (10227, 10228);

INSERT INTO reviews (booking_id, rating, comment) VALUES (10228, 2, 'Had to wait 20 minutes.');
