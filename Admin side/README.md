# Online Store Project

A complete online store system with admin panel, user authentication, product management, and order processing.

## Project Structure


project/
├── admin_pages/ # Admin panel pages
│ ├── index.php # Admin dashboard
│ ├── brand.php # Brand management
│ ├── orders_list.php # Orders list
│ ├── order_view.php # Order details
│ ├── invoice.php # Invoice generator
│ └── header.php # Common admin header
├── css/
│ └── admin_style.css # Admin styles
├── js/
│ └── admin_script.js # Admin JavaScript
├── log_pages/ # Authentication pages
│ ├── login.php # Login page
│ ├── logout.php # Logout handler
│ ├── signup.php # Registration page
│ └── social_handler.php # Social login
├── user_pages/ # User pages (to be developed)
├── uploads/ # Upload directories
│ ├── images/ # Product images
│ ├── videos/ # Product videos
│ └── brand/ # Brand logos
├── index.php # Home page
├── products.php # Products management
├── db_connect.php # Database connection
├── .htaccess # Server configuration
└── README.md # This file



## Features

### Admin Panel
- Dashboard with analytics
- Product management (CRUD)
- Category management
- Order management
- Brand settings
- Invoice generation

### User Features
- User registration/login
- Social login (Google, Microsoft, Yahoo)
- Product browsing
- Shopping cart (to be implemented)
- Order history (to be implemented)

### Technical Features
- Responsive design (Bootstrap 5)
- PDO database connection
- Session-based authentication
- File upload handling
- Print-ready invoices
- Social media integration

## Installation

1. **Database Setup**
```sql
-- Create database
CREATE DATABASE online_store;
USE online_store;

-- Create users table
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    full_name VARCHAR(100),
    email VARCHAR(150) UNIQUE,
    phone VARCHAR(20),
    password VARCHAR(255),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create admin_users table
CREATE TABLE admin_users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE,
    email VARCHAR(150) UNIQUE,
    password VARCHAR(255),
    role ENUM('admin', 'manager') DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default admin (password: admin123)
INSERT INTO admin_users (username, email, password) 
VALUES ('admin', 'admin@store.com', '$2y$10$YourHashedPasswordHere');

-- Create products table
CREATE TABLE products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255),
    category_id INT,
    price DECIMAL(10,2),
    discount_price DECIMAL(10,2) DEFAULT 0,
    stock INT DEFAULT 0,
    stock_status ENUM('in_stock','out_of_stock','preorder') DEFAULT 'in_stock',
    description TEXT,
    attributes JSON,
    video VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Create categories table
CREATE TABLE categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create product_images table
CREATE TABLE product_images (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT,
    filename VARCHAR(255),
    is_main TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Create orders table
CREATE TABLE orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    total_amount DECIMAL(10,2),
    status ENUM('pending','paid','shipped','completed','cancelled') DEFAULT 'pending',
    tracking_number VARCHAR(100),
    invoice_number VARCHAR(50),
    cancelled_reason TEXT,
    shipped_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Create order_items table
CREATE TABLE order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT,
    product_id INT,
    quantity INT,
    price DECIMAL(10,2),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Create order_notes table (optional)
CREATE TABLE order_notes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT,
    admin_id INT,
    note TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admin_users(id)
);