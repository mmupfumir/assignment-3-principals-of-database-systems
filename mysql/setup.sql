DROP DATABASE IF EXISTS student_passwords;
DROP USER IF EXISTS 'passwords_user'@'localhost';

-- Create database
CREATE DATABASE student_passwords;
USE student_passwords;

-- Create user (NO PASSWORD)
CREATE USER 'passwords_user'@'localhost';
GRANT ALL PRIVILEGES ON student_passwords.* TO 'passwords_user'@'localhost';
FLUSH PRIVILEGES;

-- Drop old tables if re-running
DROP TABLE IF EXISTS entries;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS websites;

-- Users table
CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(50),
  last_name VARCHAR(50),
  username VARCHAR(50),
  email VARCHAR(100)
);

-- Websites table
CREATE TABLE websites (
  website_id INT AUTO_INCREMENT PRIMARY KEY,
  site_name VARCHAR(100),
  url VARCHAR(255)
);

-- Entries table
CREATE TABLE entries (
  entry_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  website_id INT NOT NULL,
  password VARBINARY(255),
  comment TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_entries_user
    FOREIGN KEY (user_id) REFERENCES users(user_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_entries_website
    FOREIGN KEY (website_id) REFERENCES websites(website_id)
    ON DELETE CASCADE
);

-- Populate users
INSERT INTO users (first_name, last_name, username, email) VALUES
('Mason', 'Fletcher', 'mflash', 'masonf@photoverse.com'),
('Ivy', 'Campos', 'iclight', 'ivy.campos@photoverse.com'),
('Caleb', 'Nguyen', 'calenshot', 'calebn@shutterpost.com'),
('Riley', 'Holloway', 'rileyh', 'riley@filmgrain.io'),
('Sienna', 'Brooks', 'siennab', 'sienna@exposuremail.com'),
('Arjun', 'Patel', 'arjphoto', 'arjunp@creatorsnet.com'),
('Noah', 'Delgado', 'nodel', 'noah@camerahub.io'),
('Amara', 'Chen', 'amchen', 'amara@lightcrafts.net'),
('Elijah', 'Moreno', 'emclick', 'elijah@lensfolio.com'),
('Talia', 'Wright', 'twright', 'talia@pixelset.com');

-- Populate websites
INSERT INTO websites (site_name, url) VALUES
('500px', 'https://500px.com'),
('Pixpa', 'https://pixpa.com'),
('Flickr', 'http://flickr.com'),
('SmugMug', 'https://smugmug.com'),
('Behance', 'https://behance.net'),
('Unsplash', 'http://unsplash.com'),
('PhotoShelter', 'https://photoshelter.com'),
('Zenfolio', 'http://zenfolio.com'),
('VSCO', 'http://vsco.co'),
('Pexels', 'https://pexels.com');

-- Populate entries
INSERT INTO entries (user_id, website_id, password, comment) VALUES
(1, 1, AES_ENCRYPT('mflash500', 'photoKey2025'), 'Main portfolio site'),
(2, 2, AES_ENCRYPT('ivyshoots', 'photoKey2025'), 'Client gallery access'),
(3, 3, AES_ENCRYPT('snapcaleb', 'photoKey2025'), 'Old photography archive'),
(4, 4, AES_ENCRYPT('rileyfilm', 'photoKey2025'), 'Studio uploads'),
(5, 5, AES_ENCRYPT('siennaart', 'photoKey2025'), 'Creative showcase'),
(6, 6, AES_ENCRYPT('arjunsnap', 'photoKey2025'), 'Stock uploads'),
(7, 7, AES_ENCRYPT('delgphoto', 'photoKey2025'), 'Client delivery site'),
(8, 8, AES_ENCRYPT('amaralens', 'photoKey2025'), 'Personal gallery'),
(9, 9, AES_ENCRYPT('elijedit', 'photoKey2025'), 'Preset sharing'),
(10, 10, AES_ENCRYPT('taliapex', 'photoKey2025'), 'Community uploads');
