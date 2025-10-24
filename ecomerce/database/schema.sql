-- Schema do banco para ZE Shop (MySQL)
-- Instruções de uso:
-- 1) Via phpMyAdmin: Importar este arquivo em http://localhost/phpmyadmin
-- 2) Via linha de comando (Windows, XAMPP padrão, sem senha do root):
--    "C:\\xampp\\mysql\\bin\\mysql.exe" -u root < "C:\\xampp\\htdocs\\ze\\ecomerce\\database\\schema.sql"
--    Se houver senha: adicione -p e informe quando solicitado.

SET NAMES utf8mb4;
SET time_zone = "+00:00";
SET foreign_key_checks = 0;
SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';

CREATE DATABASE IF NOT EXISTS `ze_shop` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ze_shop`;

-- Tabela de usuários
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Token de recuperação de senha por usuário
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `selector` VARCHAR(32) NOT NULL,
  `token_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_selector` (`selector`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de produtos
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `image` VARCHAR(512) NOT NULL,
  `description` TEXT NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  FULLTEXT KEY `ft_name_desc` (`name`, `description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados iniciais de produtos
INSERT INTO `products` (`name`, `price`, `image`, `description`, `category`) VALUES
('Geladeira Frost Free 400L', 2999.90, 'https://images.unsplash.com/photo-1586201375759-9cd1544d58d4?auto=format&fit=crop&w=1200&q=60', 'Geladeira Frost Free com controle de temperatura e prateleiras ajustáveis.', 'Refrigeradores'),
('Fogão 5 Bocas Inox', 1799.00, 'https://images.unsplash.com/photo-1604335399105-a0c0228ea3ce?auto=format&fit=crop&w=1200&q=60', 'Fogão inox com 5 bocas e acendimento automático.', 'Fogões'),
('Micro-ondas 30L', 699.00, 'https://images.unsplash.com/photo-1616596873926-7ae2a1e18d42?auto=format&fit=crop&w=1200&q=60', 'Micro-ondas com 10 níveis de potência e função descongelar.', 'Cozinha'),
('Máquina de Lavar 12kg', 2499.90, 'https://images.unsplash.com/photo-1563729784474-d77dbb933a9e?auto=format&fit=crop&w=1200&q=60', 'Lavadora 12kg com painel digital e diversas funções de lavagem.', 'Lavanderia'),
('Lava-louças 14 Serviços', 3299.00, 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=1200&q=60', 'Lava-louças com 6 programas e baixo consumo de água.', 'Cozinha'),
('Aspirador de Pó 2000W', 499.90, 'https://images.unsplash.com/photo-1603715740880-7b8d74aeee6e?auto=format&fit=crop&w=1200&q=60', 'Aspirador potente com filtro HEPA e acessórios.', 'Limpeza'),
('Ar-Condicionado Split 12000 BTUs', 2599.90, 'https://images.unsplash.com/photo-1597076545392-6b5ac1bdc582?auto=format&fit=crop&w=1200&q=60', 'Split 12000 BTUs com função inverter e controle remoto.', 'Climatização'),
('Forno Elétrico 45L', 899.00, 'https://images.unsplash.com/photo-1573788867932-bf0b3b4e1509?auto=format&fit=crop&w=1200&q=60', 'Forno elétrico com timer e controle de temperatura.', 'Cozinha');

SET foreign_key_checks = 1;
