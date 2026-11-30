-- Cabeçalho gerado automaticamente pelo phpMyAdmin documentando ambiente e versões (MySQL 9.1 / PHP 8.3)
-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 09/07/2026 às 12:29
-- Versão do servidor: 9.1.0
-- Versão do PHP: 8.3.14

-- Impede que o MySQL gere um novo ID autoincremental caso seja inserido explicitamente o valor 0
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
-- Inicia uma transação atômica: ou todo o script é executado com sucesso, ou nada é aplicado
START TRANSACTION;
-- Padroniza o fuso horário da sessão de importação em UTC (+00:00)
SET time_zone = "+00:00";

-- Diretivas condicionais do MySQL para preservar a codificação utf8mb4 durante a importação do dump
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `loginsimples3`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuarios`
--

-- Remove a tabela caso já exista para permitir recriação limpa do schema
DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE IF NOT EXISTS `usuarios` (
  -- Chave Primária (PK) numérica autoincremental que identifica unicamente cada conta
  `id` int NOT NULL AUTO_INCREMENT,
  -- Nome completo do cidadão, moderador ou administrador
  `nome` varchar(100) NOT NULL,
  -- E-mail utilizado como login único de acesso
  `usuario` varchar(100) NOT NULL,
  -- VARCHAR(255) escolhido para armazenar com folga o hash gerado por password_hash() (Bcrypt gera 60 caracteres, mas algoritmos futuros podem gerar hashes maiores)
  `senha` varchar(255) NOT NULL,
  -- Controle de Acesso Baseado em Papéis (RBAC): assume 'comum' por padrão (DEFAULT) para que cadastros públicos nunca nasçam com privilégios elevados
  `nivel` varchar(20) DEFAULT 'comum',
  PRIMARY KEY (`id`),
  -- Restrição UNIQUE: garante integridade no banco impedindo dois cadastros com o mesmo e-mail (gera erro 1062 tratado no PHP)
  UNIQUE KEY `usuario` (`usuario`)
) ENGINE=MyISAM AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Despejando dados para a tabela `usuarios`
--

-- Carga inicial (Seed): insere um usuário comum e o administrador inicial já com senhas criptografadas ($2y$10$...)
INSERT INTO `usuarios` (`id`, `nome`, `usuario`, `senha`, `nivel`) VALUES
(1, 'Rafael', 'rafael@gmail.com', '$2y$10$bHdsWpQ4YRjvrXTyB5cJd.Ndri0A/WSym.oKqk9A6VZQ0Pdnczzcm', 'comum'),
(2, 'Rodrigo Ranza', 'rodrigo@gmail', '$2y$10$tb.GoBLJktnETS7vyp2elOcHD59LlN/aXXwvaU1DwDJjqMEExEyny', 'administrador');

-- Confirma e grava permanentemente todas as alterações da transação no banco
COMMIT;

-- Restaura as variáveis de ambiente originais de codificação do cliente MySQL
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;