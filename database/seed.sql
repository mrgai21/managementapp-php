-- ============================================================
--  AL-ARABI Shipment System - demo data
--  Import schema.sql first, then this file.
--  All demo passwords are shown in README.md
-- ============================================================

SET NAMES utf8mb4;

-- users -----------------------------------------------------
INSERT INTO users (id, name, email, password_hash, role, phone) VALUES
(1, 'Mohamed Ramadan', 'admin@alarabi.test', '$2y$12$KJKqGt//iqExw/oUKiW4iO3LtKNRknO0B77uQdTxToPgcYbHDm.d2', 'admin', '01000000001'),
(2, 'Nour El-Sayed', 'trader@alarabi.test', '$2y$12$6cLKsay512eRGXCAG06qju8Yo4NdVyOIGnS7sMO8xlG2M2a3C3wYu', 'trader', '01000000002'),
(3, 'Karim Adel', 'delivery@alarabi.test', '$2y$12$lI5rdvxblrrFqp.LBB57L.t9ZNhn15nAnRs6FStFd6e4xpStnO5U.', 'delivery', '01000000003'),
(4, 'Sara Hassan', 'sara@alarabi.test', '$2y$12$KJKqGt//iqExw/oUKiW4iO3LtKNRknO0B77uQdTxToPgcYbHDm.d2', 'admin', '01000000004'),
(5, 'Ahmed Fathy', 'ahmed@alarabi.test', '$2y$12$KJKqGt//iqExw/oUKiW4iO3LtKNRknO0B77uQdTxToPgcYbHDm.d2', 'admin', '01000000005'),
(6, 'Amir Mostafa', 'amir@alarabi.test', '$2y$12$6cLKsay512eRGXCAG06qju8Yo4NdVyOIGnS7sMO8xlG2M2a3C3wYu', 'trader', '01000000006'),
(7, 'Hoda Kamal', 'hoda@alarabi.test', '$2y$12$6cLKsay512eRGXCAG06qju8Yo4NdVyOIGnS7sMO8xlG2M2a3C3wYu', 'trader', '01000000007'),
(8, 'Mahmoud Ali', 'mahmoud@alarabi.test', '$2y$12$lI5rdvxblrrFqp.LBB57L.t9ZNhn15nAnRs6FStFd6e4xpStnO5U.', 'delivery', '01000000008'),
(9, 'Hassan Omar', 'hassan@alarabi.test', '$2y$12$lI5rdvxblrrFqp.LBB57L.t9ZNhn15nAnRs6FStFd6e4xpStnO5U.', 'delivery', '01000000009');

-- settings --------------------------------------------------
INSERT INTO settings (setting_key, setting_value) VALUES
('company_name', 'AL-ARABI Shipment System'),
('company_phone', '0223456789'),
('currency', 'EGP'),
('cod_fee_pct', '1.00'),
('vat_pct', '14.00'),
('default_receive_fee_pct', '8.00'),
('default_rejection_fee_pct', '2.00'),
('default_delivery_pct', '40.00'),
('remittance_days', '7'),
('order_prefix', 'ORD');

-- governorates ----------------------------------------------
INSERT INTO governorates (id, name) VALUES
(1, 'Cairo'),
(2, 'Giza'),
(3, 'Alexandria'),
(4, 'Fayoum');

-- cities ----------------------------------------------------
INSERT INTO cities (id, governorate_id, name, shipping_fee, pickup_fee) VALUES
(1, 1, 'Nasr City', 95.00, 45.00),
(2, 1, 'Maadi', 95.00, 45.00),
(3, 1, 'Heliopolis', 95.00, 45.00),
(4, 2, 'Dokki', 90.00, 40.00),
(5, 2, '6 October', 105.00, 50.00),
(6, 3, 'Smouha', 110.00, 55.00),
(7, 4, 'Fayoum City', 140.00, 65.00);

-- regions ---------------------------------------------------
INSERT INTO regions (id, city_id, name, shipping_fee, city_fee) VALUES
(1, 1, 'Zahraa Nasr City', 95.00, 10.00),
(2, 1, 'Downtown Nasr City', 95.00, 10.00),
(3, 2, 'Degla', 95.00, 10.00),
(4, 2, 'Sarayat Maadi', 100.00, 15.00),
(5, 3, 'Roxy', 95.00, 10.00),
(6, 3, 'Sheraton', 100.00, 15.00),
(7, 4, 'Dokki', 90.00, 10.00),
(8, 4, 'Behooth', 90.00, 10.00),
(9, 5, 'First District', 105.00, 15.00),
(10, 5, 'Dreamland', 115.00, 20.00),
(11, 6, 'Smouha', 110.00, 15.00),
(12, 6, 'Sidi Gaber', 110.00, 15.00),
(13, 7, 'Downtown Fayoum', 140.00, 20.00),
(14, 7, 'Fayoum East', 145.00, 25.00);

-- branches --------------------------------------------------
INSERT INTO branches (id, name, city_id, phone) VALUES
(1, 'Cairo Main', 1, '0223456789'),
(2, 'Giza Branch', 4, '0237654321'),
(3, 'Alexandria Branch', 6, '0348765432'),
(4, 'Fayoum Branch', 7, '0846543210');

-- traders ---------------------------------------------------
INSERT INTO traders (id, user_id, store_name, governorate_id, address, receive_fee_pct, rejection_fee_pct, special_pricing, send_report) VALUES
(1, 2, 'Fresh Market', 1, '12 El-Nasr St, Nasr City', 8.00, 2.00, 0, 1),
(2, 6, 'Amir Stores', 2, '4 El-Horreya Rd, Dokki', 7.00, 1.50, 1, 1),
(3, 7, 'Nour Pharmacy Supplies', 3, '18 Victor Emanuel Sq, Smouha', 9.00, 2.50, 0, 0);

-- trader special prices (only where special_pricing = 1) ----
INSERT INTO trader_prices (trader_id, city_id, price) VALUES
(2, 5, '95.00'),
(2, 7, '130.00');

-- delivery agents -------------------------------------------
INSERT INTO delivery_agents (id, user_id, vehicle_no, company_pct, delivery_pct, commission_type, per_order_fee, address) VALUES
(1, 3, '212 SAW', 60.00, 40.00, 'percent', 0.00, '14 El-Tahrir St, Dokki'),
(2, 8, '418 MNH', 60.00, 40.00, 'percent', 0.00, '9 Safir Sq, Smouha'),
(3, 9, '731 FAY', 65.00, 35.00, 'percent', 0.00, '3 Saad Zaghloul St, Fayoum');

-- agent serviced branches -----------------------------------
INSERT INTO agent_branches (agent_id, branch_id) VALUES
(1, 1), (1, 2), (2, 1), (2, 3), (3, 2), (3, 4);

-- employees -------------------------------------------------
INSERT INTO employees (id, user_id, branch_id, job_title, bank_name, address) VALUES
(1, 4, 1, 'Accountant', 'CIB', '22 Makram Ebeid St, Nasr City'),
(2, 5, 2, 'Dispatcher', 'NBE', '7 El-Gamaa St, Dokki'),
(3, 1, 1, 'Manager', 'CIB', '5 Abbas El-Akkad St, Nasr City');

-- permissions matrix ----------------------------------------
INSERT INTO permissions (role, page, can_view, can_add, can_edit, can_delete) VALUES
('admin', 'dashboard', 1, 1, 1, 1),
('admin', 'orders', 1, 1, 1, 1),
('admin', 'traders', 1, 1, 1, 1),
('admin', 'deliveries', 1, 1, 1, 1),
('admin', 'employees', 1, 1, 1, 1),
('admin', 'cities', 1, 1, 1, 1),
('admin', 'regions', 1, 1, 1, 1),
('admin', 'trader_view', 1, 1, 1, 1),
('admin', 'reports', 1, 1, 1, 1),
('admin', 'permissions', 1, 1, 1, 1),
('admin', 'settings', 1, 1, 1, 1),
('trader', 'dashboard', 1, 0, 0, 0),
('trader', 'orders', 1, 1, 0, 0),
('trader', 'traders', 0, 0, 0, 0),
('trader', 'deliveries', 0, 0, 0, 0),
('trader', 'employees', 0, 0, 0, 0),
('trader', 'cities', 0, 0, 0, 0),
('trader', 'regions', 0, 0, 0, 0),
('trader', 'trader_view', 1, 1, 0, 0),
('trader', 'reports', 1, 0, 0, 0),
('trader', 'permissions', 0, 0, 0, 0),
('trader', 'settings', 0, 0, 0, 0),
('delivery', 'dashboard', 1, 0, 0, 0),
('delivery', 'orders', 1, 0, 1, 0),
('delivery', 'traders', 0, 0, 0, 0),
('delivery', 'deliveries', 0, 0, 0, 0),
('delivery', 'employees', 0, 0, 0, 0),
('delivery', 'cities', 0, 0, 0, 0),
('delivery', 'regions', 0, 0, 0, 0),
('delivery', 'trader_view', 0, 0, 0, 0),
('delivery', 'reports', 0, 0, 0, 0),
('delivery', 'permissions', 0, 0, 0, 0),
('delivery', 'settings', 0, 0, 0, 0);

-- orders ----------------------------------------------------
INSERT INTO orders (id, order_no, trader_id, created_by, customer_name, phone1, phone2, email, governorate_id, city_id, region_id, address, inside_street, branch_id, delivery_type, shipping_type, paying_type, order_cost, total_weight, shipping_fee, cod_fee, handling_fee, rejection_fee, agent_commission, notes, status, agent_id, created_at, delivered_at) VALUES
(1, 'ORD-2026-0001', 1, 1, 'Salma Ibrahim', '01011112222', NULL, 'salma.ibrahim@example.com', 1, 1, 1, 'Street 11, Zahraa Nasr City', 0, 2, 'home', 'normal', 'cod', 1250.00, 1.500, 95.00, 12.50, 100.00, 0.00, 38.00, NULL, 'delivered', 1, '2026-12-02 10:15:00', '2026-12-03 14:20:00'),
(2, 'ORD-2026-0002', 2, 1, 'Omar Khaled', '01022223333', NULL, 'omar.khaled@example.com', 2, 4, 7, 'Street 12, Dokki', 0, 1, 'home', 'normal', 'cod', 860.00, 0.800, 90.00, 8.60, 60.20, 0.00, 36.00, NULL, 'delivered', 1, '2026-12-03 09:40:00', '2026-12-04 11:05:00'),
(3, 'ORD-2026-0003', 3, 1, 'Dina Samir', '01033334444', NULL, 'dina.samir@example.com', 3, 6, 11, 'Street 13, Smouha', 0, 3, 'home', 'normal', 'cod', 2340.00, 2.300, 110.00, 23.40, 210.60, 0.00, 44.00, NULL, 'delivered', 2, '2026-12-04 13:10:00', '2026-12-06 16:45:00'),
(4, 'ORD-2026-0004', 1, 1, 'Youssef Adel', '01044445555', NULL, 'youssef.adel@example.com', 1, 2, 4, 'Street 14, Sarayat Maadi', 0, 3, 'home', 'normal', 'cod', 640.00, 0.600, 100.00, 0.00, 0.00, 12.80, 0.00, NULL, 'cancelled', 1, '2026-12-05 11:20:00', NULL),
(5, 'ORD-2026-0005', 2, 1, 'Mona Fathy', '01055556666', NULL, 'mona.fathy@example.com', 2, 5, 10, 'Street 15, Dreamland', 0, 2, 'home', 'normal', 'cod', 1980.00, 3.100, 95.00, 19.80, 138.60, 0.00, 38.00, NULL, 'delivered', 1, '2026-12-06 08:55:00', '2026-12-07 12:30:00'),
(6, 'ORD-2026-0006', 1, 1, 'Hassan Nabil', '01066667777', NULL, 'hassan.nabil@example.com', 1, 3, 5, 'Street 16, Roxy', 0, 4, 'home', 'normal', 'cod', 310.00, 0.400, 95.00, 3.10, 24.80, 0.00, 38.00, NULL, 'delivered', 1, '2026-12-08 15:05:00', '2026-12-09 10:10:00'),
(7, 'ORD-2026-0007', 3, 1, 'Rania Mahmoud', '01077778888', NULL, 'rania.mahmoud@example.com', 4, 7, 13, 'Street 17, Downtown Fayoum', 0, 4, 'home', 'normal', 'cod', 1120.00, 1.200, 140.00, 0.00, 0.00, 28.00, 0.00, NULL, 'cancelled', 3, '2026-12-09 10:30:00', NULL),
(8, 'ORD-2026-0008', 1, 1, 'Ahmed Zaki', '01088889999', NULL, 'ahmed.zaki@example.com', 1, 1, 2, 'Street 18, Downtown Nasr City', 0, 2, 'home', 'normal', 'cod', 2750.00, 4.500, 95.00, 27.50, 220.00, 0.00, 38.00, NULL, 'delivered', 2, '2026-12-11 09:00:00', '2026-12-12 13:40:00'),
(9, 'ORD-2026-0009', 2, 1, 'Nada Sherif', '01099990000', NULL, 'nada.sherif@example.com', 2, 4, 8, 'Street 19, Behooth', 0, 1, 'home', 'normal', 'cod', 520.00, 0.700, 90.00, 5.20, 36.40, 0.00, 36.00, NULL, 'delivered', 1, '2026-12-13 14:25:00', '2026-12-14 15:15:00'),
(10, 'ORD-2026-0010', 1, 1, 'Tarek Fouad', '01100001111', NULL, 'tarek.fouad@example.com', 2, 5, 9, 'Street 20, First District', 0, 2, 'home', 'normal', 'cod', 1480.00, 1.900, 105.00, 0.00, 0.00, 0.00, 0.00, NULL, 'shipping', 1, '2026-12-17 10:40:00', NULL),
(11, 'ORD-2026-0011', 3, 1, 'Aya Hany', '01111112222', NULL, 'aya.hany@example.com', 3, 6, 12, 'Street 21, Sidi Gaber', 0, 3, 'home', 'normal', 'cod', 930.00, 1.000, 110.00, 0.00, 0.00, 0.00, 0.00, NULL, 'shipping', 2, '2026-12-18 12:05:00', NULL),
(12, 'ORD-2026-0012', 1, 1, 'Mostafa Gamal', '01122223333', NULL, 'mostafa.gamal@example.com', 1, 2, 3, 'Street 22, Degla', 0, 3, 'home', 'normal', 'cod', 760.00, 0.900, 95.00, 0.00, 0.00, 0.00, 0.00, NULL, 'pending', 1, '2026-12-19 09:15:00', NULL),
(13, 'ORD-2026-0013', 2, 1, 'Heba Adel', '01133334444', NULL, 'heba.adel@example.com', 4, 7, 14, 'Street 23, Fayoum East', 0, 4, 'home', 'normal', 'cod', 1650.00, 2.000, 130.00, 0.00, 0.00, 0.00, 0.00, NULL, 'pending', 3, '2026-12-20 16:20:00', NULL),
(14, 'ORD-2026-0014', 1, 1, 'Sherif Younes', '01144445555', NULL, 'sherif.younes@example.com', 1, 3, 6, 'Street 24, Sheraton', 0, 4, 'home', 'normal', 'cod', 430.00, 0.500, 100.00, 0.00, 0.00, 0.00, 0.00, NULL, 'new', NULL, '2026-12-21 10:00:00', NULL);

-- order items -----------------------------------------------
INSERT INTO order_items (order_id, product_name, quantity, weight_kg) VALUES
(1, 'Rice 5kg bag', 4, 0.900),
(1, 'Cooking oil 1L', 6, 0.600),
(2, 'Laundry detergent 4kg', 2, 0.800),
(3, 'Baby diapers pack', 5, 1.400),
(3, 'Wet wipes', 6, 0.900),
(4, 'Sugar 1kg', 10, 0.600),
(5, 'Water filter cartridge', 3, 2.100),
(5, 'Filter housing', 1, 1.000),
(6, 'Tea box 250g', 4, 0.400),
(7, 'Pasta carton', 2, 1.200),
(8, 'Air fryer', 1, 3.500),
(8, 'Baking tray', 2, 1.000),
(9, 'Shampoo 400ml', 3, 0.700),
(10, 'Milk powder tin', 6, 1.900),
(11, 'Face cream', 3, 0.400),
(11, 'Sunscreen', 2, 0.600),
(12, 'Notebooks pack', 5, 0.900),
(13, 'Olive oil 1L', 4, 2.000),
(14, 'Batteries AA pack', 3, 0.500);

-- order status history --------------------------------------
INSERT INTO order_status_history (order_id, status, note, changed_by, created_at) VALUES
(1, 'new', 'Order created', 1, '2026-12-02 10:15:00'),
(1, 'pending', 'Confirmed with trader', 1, '2026-12-02 10:15:00'),
(1, 'shipping', 'Handed to the delivery agent', 1, '2026-12-02 10:15:00'),
(1, 'delivered', 'Delivered and cash collected', 1, '2026-12-02 10:15:00'),
(2, 'new', 'Order created', 1, '2026-12-03 09:40:00'),
(2, 'pending', 'Confirmed with trader', 1, '2026-12-03 09:40:00'),
(2, 'shipping', 'Handed to the delivery agent', 1, '2026-12-03 09:40:00'),
(2, 'delivered', 'Delivered and cash collected', 1, '2026-12-03 09:40:00'),
(3, 'new', 'Order created', 1, '2026-12-04 13:10:00'),
(3, 'pending', 'Confirmed with trader', 1, '2026-12-04 13:10:00'),
(3, 'shipping', 'Handed to the delivery agent', 1, '2026-12-04 13:10:00'),
(3, 'delivered', 'Delivered and cash collected', 1, '2026-12-04 13:10:00'),
(4, 'new', 'Order created', 1, '2026-12-05 11:20:00'),
(4, 'pending', 'Confirmed with trader', 1, '2026-12-05 11:20:00'),
(4, 'cancelled', 'Customer refused the parcel', 1, '2026-12-05 11:20:00'),
(5, 'new', 'Order created', 1, '2026-12-06 08:55:00'),
(5, 'pending', 'Confirmed with trader', 1, '2026-12-06 08:55:00'),
(5, 'shipping', 'Handed to the delivery agent', 1, '2026-12-06 08:55:00'),
(5, 'delivered', 'Delivered and cash collected', 1, '2026-12-06 08:55:00'),
(6, 'new', 'Order created', 1, '2026-12-08 15:05:00'),
(6, 'pending', 'Confirmed with trader', 1, '2026-12-08 15:05:00'),
(6, 'shipping', 'Handed to the delivery agent', 1, '2026-12-08 15:05:00'),
(6, 'delivered', 'Delivered and cash collected', 1, '2026-12-08 15:05:00'),
(7, 'new', 'Order created', 1, '2026-12-09 10:30:00'),
(7, 'pending', 'Confirmed with trader', 1, '2026-12-09 10:30:00'),
(7, 'cancelled', 'Customer refused the parcel', 1, '2026-12-09 10:30:00'),
(8, 'new', 'Order created', 1, '2026-12-11 09:00:00'),
(8, 'pending', 'Confirmed with trader', 1, '2026-12-11 09:00:00'),
(8, 'shipping', 'Handed to the delivery agent', 1, '2026-12-11 09:00:00'),
(8, 'delivered', 'Delivered and cash collected', 1, '2026-12-11 09:00:00'),
(9, 'new', 'Order created', 1, '2026-12-13 14:25:00'),
(9, 'pending', 'Confirmed with trader', 1, '2026-12-13 14:25:00'),
(9, 'shipping', 'Handed to the delivery agent', 1, '2026-12-13 14:25:00'),
(9, 'delivered', 'Delivered and cash collected', 1, '2026-12-13 14:25:00'),
(10, 'new', 'Order created', 1, '2026-12-17 10:40:00'),
(10, 'pending', 'Confirmed with trader', 1, '2026-12-17 10:40:00'),
(10, 'shipping', 'Handed to the delivery agent', 1, '2026-12-17 10:40:00'),
(11, 'new', 'Order created', 1, '2026-12-18 12:05:00'),
(11, 'pending', 'Confirmed with trader', 1, '2026-12-18 12:05:00'),
(11, 'shipping', 'Handed to the delivery agent', 1, '2026-12-18 12:05:00'),
(12, 'new', 'Order created', 1, '2026-12-19 09:15:00'),
(12, 'pending', 'Confirmed with trader', 1, '2026-12-19 09:15:00'),
(13, 'new', 'Order created', 1, '2026-12-20 16:20:00'),
(13, 'pending', 'Confirmed with trader', 1, '2026-12-20 16:20:00'),
(14, 'new', 'Order created', 1, '2026-12-21 10:00:00');
