-- =============================================
-- Caminhos da História - Uruguaiana
-- Migração: causos + linha do tempo (imagens)
-- Executar no mesmo banco: loginsimples3
-- (rodar depois de locais.sql já ter sido executado)
-- =============================================

-- ---------- Causos enviados pela comunidade ----------
-- Apaga a tabela se já existir para evitar conflitos ao reexecutar o script de migração
DROP TABLE IF EXISTS `causos`;
CREATE TABLE IF NOT EXISTS `causos` (
  -- Chave Primária (PK) autoincremental do relato
  `id` int NOT NULL AUTO_INCREMENT,
  -- Referência ao ponto histórico da tabela 'locais' (relacionamento 1:N)
  `local_id` int NOT NULL,
  -- Referência ao autor da tabela 'usuarios' (relacionamento 1:N)
  `usuario_id` int NOT NULL,
  -- Título resumido do causo
  `titulo` varchar(150) NOT NULL,
  -- Tipo TEXT usado em vez de VARCHAR para comportar relatos longos da história oral sem truncar o texto
  `texto` text NOT NULL,
  -- Controle de fluxo de moderação: inicia sempre como 'pendente' até aprovação/rejeição do moderador
  `status` varchar(20) NOT NULL DEFAULT 'pendente', -- pendente | aprovado | rejeitado
  -- Carimbo automático de data/hora gerado pelo MySQL no momento do envio
  `data_cadastro` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  -- Índices secundários (KEY) para otimizar a performance das consultas com JOIN no mapa e no painel
  KEY `local_id` (`local_id`),
  KEY `usuario_id` (`usuario_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ---------- Imagens por período (linha do tempo do modal) ----------
DROP TABLE IF EXISTS `locais_imagens`;
CREATE TABLE IF NOT EXISTS `locais_imagens` (
  -- Chave Primária (PK) autoincremental da fotografia histórica
  `id` int NOT NULL AUTO_INCREMENT,
  -- Referência ao ponto histórico da tabela 'locais' (relacionamento 1:N)
  `local_id` int NOT NULL,
  -- Época ou ano da fotografia exibido nas abas da linha do tempo (ex: "1920", "Década de 1950")
  `periodo` varchar(100) NOT NULL,
  -- Caminho relativo do arquivo de imagem armazenado na pasta 'uploads/locais/'
  `imagem` varchar(255) NOT NULL,
  -- Crédito, fonte ou descrição contextual da imagem
  `legenda` varchar(255),
  -- Campo numérico para ordenar cronologicamente as abas no modal
  `ordem` int DEFAULT 0,
  PRIMARY KEY (`id`),
  -- Índice secundário para acelerar o carregamento das fotos ao abrir um local no mapa
  KEY `local_id` (`local_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ---------- Nova categoria "Patrimônios Imateriais" ----------
-- (a categoria não precisa de tabela própria, já que `locais.categoria` é texto livre;
--  basta selecioná-la no formulário do admin-locais.php)