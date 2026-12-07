
CREATE TABLE categories (
id                  int GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
name                TEXT NOT NULL UNIQUE
);

CREATE TABLE products (
id                  int GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
category_id         int NOT NULL REFERENCES categories(id),
name                varchar(80) NOT NULL,
description         varchar(500) NOT NULL,
price               NUMERIC(10,2) NOT NULL CHECK (price > 0),
stock               int NOT NULL CHECK (stock >= 0),
image_url           TEXT, 
active              boolean NOT NULL DEFAULT true
);

CREATE TABLE orders (
id                  int GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
customer_name       varchar(100) NOT NULL,
customer_email      varchar(255) NOT NULL,
subtotal            NUMERIC(10,2) NOT NULL CHECK (subtotal >= 0),
tax                 NUMERIC(10,2) NOT NULL CHECK (tax >= 0),
total               NUMERIC(10,2) NOT NULL CHECK (total >= 0),
created_at          TIMESTAMPTZ NOT NULL DEFAULT now()   
);

CREATE TABLE order_items (
id                  int GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
order_id            int NOT NULL REFERENCES orders(id) ON DELETE CASCADE, 
product_id          int NOT NULL REFERENCES products(id),                  
quantity            int NOT NULL CHECK (quantity > 0),
unit_price          NUMERIC(10,2) NOT NULL CHECK (unit_price > 0),         
UNIQUE (order_id, product_id)                                              
);

INSERT INTO categories (name) VALUES ('Sports'), ('Cooking'), ('Gaming');

INSERT INTO products (category_id, name, description, price, stock, image_url) VALUES
(1, 'Soccer ball',   'Size 5 match ball with machine-stitched panels.', 24.99, 8,  'https://placehold.co/400x300?text=Soccer+ball'),
(1, 'Basketball',    'Indoor/outdoor composite leather basketball.', 29.99, 0,  'https://placehold.co/400x300?text=Basketball'),
(1, 'Tennis racket', 'Lightweight graphite racket with a large sweet spot, pre-strung at mid tension, and a cushioned grip for comfort during long matches. Comes with a protective cover.', 59.99, 4, 'https://placehold.co/400x300?text=Tennis+racket'),
(2, 'Chef knife',    '8-inch stainless steel chef knife.', 44.99, 6, 'https://placehold.co/400x300?text=Chef+knife'),
(2, 'Cast iron pan', 'Pre-seasoned 12-inch cast iron skillet.', 37.50, 2, 'https://placehold.co/400x300?text=Cast+iron+pan'),
(2, 'Whisk',         'Stainless steel balloon whisk.', 8.99, 30, 'https://placehold.co/400x300?text=Whisk'),
(3, 'Gaming PC',          'Prebuilt desktop with a mid-range graphics card, 16 GB RAM and a 1 TB SSD.', 1249.99, 3, 'https://placehold.co/400x300?text=Gaming+PC'),
(3, 'Controller grips',   'Silicone thumb grips for console controllers, 8-pack.', 14.99, 40, 'https://placehold.co/400x300?text=Controller+grips'),
(3, 'Gaming mouse',       'Wired RGB mouse with adjustable DPI.', 19.99, 1, 'https://placehold.co/400x300?text=Gaming+mouse');

INSERT INTO orders (customer_name, customer_email, subtotal, tax, total) VALUES
('Test Customer', 'test1@example.com', 79.96, 5.30, 85.26),
('Test Customer', 'test2@example.com', 59.98, 3.97, 63.95);

INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES
(1, 1, 2, 24.99), (1, 8, 2, 14.99),
(2, 1, 1, 24.99), (2, 4, 1, 34.99);

