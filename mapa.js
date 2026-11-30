// =============================================
// Caminhos da História - Uruguaiana
// mapa.js — Mapa Histórico Interativo (Leaflet)
// =============================================

// Variáveis de estado global da aplicação no front-end
let mapa;
let marcadores = []; // Armazena objetos { marker, dados } para permitir buscas e filtros sem novas requisições ao servidor
let categoriaAtiva = "Todos";

// Dicionário de cores (Hash Map) para diferenciar visualmente as categorias culturais/históricas no mapa
const coresCategoria = {
    'Patrimônio Histórico':    '#c9a227',
    'Patrimônio Religioso':    '#e0a83e',
    'Patrimônios Imateriais':  '#8e44ad',
    'Cultura':                 '#2c2c2c',
    'Tradição Gaúcha':         '#C0392B',
    'Turismo':                 '#27ae60',
    'Integração Regional':     '#3498db'
};

// Retorna a cor correspondente à categoria ou um vermelho padrão (#C0392B) caso a categoria não esteja mapeada
function corDaCategoria(categoria) {
    return coresCategoria[categoria] || '#C0392B';
}

// Gera dinamicamente um marcador personalizado em SVG para cada categoria
function criarIconePin(cor) {
    const svg = `
        <svg width="34" height="44" viewBox="0 0 40 52" xmlns="http://www.w3.org/2000/svg">
            <path d="M20 2C10.6 2 3 9.6 3 19c0 13 17 31 17 31s17-18 17-31C37 9.6 29.4 2 20 2z"
                  fill="${cor}" stroke="rgba(0,0,0,0.25)" stroke-width="1"/>
            <circle cx="20" cy="19" r="7.5" fill="#ffffff"/>
        </svg>
    `;

    // Usa L.divIcon em vez de L.icon (imagem estática) para permitir injeção direta de SVG colorido via código
    return L.divIcon({
        html: svg,
        className: 'pin-icone',
        iconSize: [34, 44],
        iconAnchor: [17, 44],   // Define a ponta inferior do pino como o ponto exato da coordenada geográfica
        popupAnchor: [0, -40],  // Posiciona o balão de popup logo acima do pino
        tooltipAnchor: [0, 4]
    });
}

// Inicializa o mapa centralizado nas coordenadas geográficas de Uruguaiana-RS (-29.7555, -57.0878) com zoom nível 14
function iniciarMapa() {
    mapa = L.map('mapa').setView([-29.7555, -57.0878], 14);

    // Adiciona a camada de blocos visuais (tiles) gratuitos do OpenStreetMap
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(mapa);

    carregarLocais();
}

// Consome os dados dos pontos históricos via Fetch API (requisição assíncrona)
function carregarLocais() {
    fetch('mapa-locais.php')
        .then(resposta => resposta.json()) // Converte a resposta HTTP do PHP em objeto JavaScript
        .then(dados => {
            dados.forEach(local => criarMarcador(local)); // Itera sobre cada local retornado do banco e plota no mapa
        })
        .catch(erro => {
            console.error('Erro ao carregar os locais:', erro);
        });
}

// Cria o marcador no mapa, sua etiqueta permanente e seu popup de resumo
function criarMarcador(local) {
    const cor = corDaCategoria(local.categoria);
    const icone = criarIconePin(cor);

    const marker = L.marker([local.latitude, local.longitude], { icon: icone }).addTo(mapa);

    // Exibe o nome do local fixo abaixo do pino (permanent: true) para facilitar a exploração visual sem precisar passar o mouse
    marker.bindTooltip(local.nome, {
        permanent: true,
        direction: 'bottom',
        offset: [0, 6],
        className: 'marcador-label'
    });

    // Renderização condicional da miniatura no popup
    const imagemHtml = local.imagem
        ? `<img src="${local.imagem}" class="popup-imagem" alt="${local.nome}">`
        : '';

    // Monta o HTML do cartão resumido que aparece ao clicar no pino
    const popupHtml = `
        <div class="popup-local">
            ${imagemHtml}
            <span class="popup-categoria" style="color:${cor};">${local.categoria}</span>
            <h3>${local.nome}</h3>
            <p>${local.descricao}</p>
            <button onclick="abrirModal(${local.id})">Ver história</button>
        </div>
    `;

    marker.bindPopup(popupHtml);

    // Salva a referência do marcador junto com seus dados completos no array em memória
    marcadores.push({ marker, dados: local });
}

// ---------- Pesquisa ----------
function pesquisarLocal(termo) {
    termo = termo.trim().toLowerCase();
    if (termo === "") return;

    // Busca no array em memória o primeiro local cujo nome contenha o texto digitado
    const encontrado = marcadores.find(item =>
        item.dados.nome.toLowerCase().includes(termo)
    );

    if (encontrado) {
        // Anima suavemente a câmera do mapa até o ponto encontrado (flyTo) e abre seu popup
        mapa.flyTo(encontrado.marker.getLatLng(), 17);
        encontrado.marker.openPopup();
    }
}

// ---------- Filtros ----------
function filtrarCategoria(categoria) {
    categoriaAtiva = categoria;

    // Atualiza o estado visual (classe 'ativo') dos botões da barra de ferramentas
    document.querySelectorAll('.filtro-btn').forEach(btn => {
        btn.classList.toggle('ativo', btn.dataset.categoria === categoria);
    });

    // Adiciona ou remove camadas (markers) do mapa conforme a categoria selecionada
    marcadores.forEach(item => {
        const pertence = categoria === "Todos" || item.dados.categoria === categoria;
        if (pertence) {
            if (!mapa.hasLayer(item.marker)) mapa.addLayer(item.marker);
        } else {
            if (mapa.hasLayer(item.marker)) mapa.removeLayer(item.marker);
        }
    });
}

// ---------- Modal de detalhes ----------
let localAtualId = null;

function abrirModal(id) {
    // Recupera os dados completos do local diretamente da memória (sem nova consulta ao banco)
    const item = marcadores.find(m => m.dados.id == id);
    if (!item) return;

    const local = item.dados;
    localAtualId = local.id;

    // Preenche os campos do modal usando textContent (mais seguro que innerHTML contra ataques XSS)
    document.getElementById('modal-categoria').textContent = local.categoria;
    document.getElementById('modal-nome').textContent = local.nome;
    document.getElementById('modal-historia').textContent = local.historia || 'Sem informações registradas.';
    document.getElementById('modal-importancia').textContent = local.importancia || 'Sem informações registradas.';
    document.getElementById('modal-periodo').textContent = local.periodo_historico || 'Não informado';
    document.getElementById('modal-curiosidades').textContent = local.curiosidades || 'Sem curiosidades registradas.';

    // Exibe ou oculta a foto principal conforme disponibilidade
    const modalImagem = document.getElementById('modal-imagem');
    if (local.imagem) {
        modalImagem.src = local.imagem;
        modalImagem.style.display = 'block';
    } else {
        modalImagem.style.display = 'none';
    }

    // Constrói as subseções dinâmicas de linha do tempo e causos aprovados
    montarLinhaDoTempo(local.linha_do_tempo || []);
    montarCausos(local.causos || []);

    // Ajusta o botão de envio de causo já passando o 'local_id' via URL (Query String) para pré-selecionar o local no formulário
    var linkCauso = document.getElementById('modal-enviar-causo');
    if (usuarioLogado) {
        linkCauso.href = 'enviar-causo.php?local_id=' + local.id;
        linkCauso.textContent = '+ Contar um causo sobre este local';
    } else {
        linkCauso.href = 'login.php';
        linkCauso.textContent = 'Entre para contar um causo sobre este local';
    }

    document.getElementById('modal-overlay').classList.add('aberto');
}

function fecharModal() {
    document.getElementById('modal-overlay').classList.remove('aberto');
}

// ---------- Linha do tempo (imagens por período) ----------
function montarLinhaDoTempo(imagens) {
    const container = document.getElementById('modal-timeline');
    container.innerHTML = '';

    // Oculta toda a seção de linha do tempo caso o ponto histórico não tenha fotos de diferentes épocas
    if (!imagens.length) {
        document.getElementById('modal-timeline-wrap').style.display = 'none';
        return;
    }

    document.getElementById('modal-timeline-wrap').style.display = 'block';

    // Cria uma aba (botão) para cada período histórico cadastrado
    imagens.forEach((img, index) => {
        const tab = document.createElement('button');
        tab.className = 'timeline-tab' + (index === 0 ? ' ativo' : '');
        tab.textContent = img.periodo;
        tab.onclick = () => selecionarPeriodo(imagens, index);
        container.appendChild(tab);
    });

    // Seleciona automaticamente o primeiro período por padrão
    selecionarPeriodo(imagens, 0);
}

function selecionarPeriodo(imagens, index) {
    const img = imagens[index];

    document.querySelectorAll('.timeline-tab').forEach((tab, i) => {
        tab.classList.toggle('ativo', i === index);
    });

    document.getElementById('modal-timeline-foto').src = img.imagem;
    document.getElementById('modal-timeline-legenda').textContent = img.legenda || img.periodo;
}

// ---------- Causos aprovados ----------
function montarCausos(causos) {
    const lista = document.getElementById('modal-causos-lista');
    lista.innerHTML = '';

    if (!causos.length) {
        lista.innerHTML = '<p class="sem-causos">Nenhum causo enviado para este local ainda.</p>';
        return;
    }

    // Renderiza cada causo aprovado pela moderação dentro do modal
    causos.forEach(causo => {
        const item = document.createElement('div');
        item.className = 'causo-modal-item';
        item.innerHTML = `
            <strong>${causo.titulo}</strong>
            <p>${causo.texto}</p>
            <span class="causo-modal-autor">por ${causo.autor}</span>
        `;
        lista.appendChild(item);
    });
}

// ---------- Registro de Eventos (Event Listeners) ----------
// Aguarda o carregamento completo da árvore DOM antes de vincular os eventos aos elementos HTML
document.addEventListener('DOMContentLoaded', () => {
    iniciarMapa();

    // Dispara a pesquisa ao pressionar Enter no campo de busca
    document.getElementById('pesquisa-local').addEventListener('keyup', (e) => {
        if (e.key === 'Enter') pesquisarLocal(e.target.value);
    });

    // Vincula o clique de cada botão de categoria à função de filtragem
    document.querySelectorAll('.filtro-btn').forEach(btn => {
        btn.addEventListener('click', () => filtrarCategoria(btn.dataset.categoria));
    });

    // Permite fechar o modal tanto pelo botão 'X' quanto clicando na área escura externa (overlay)
    document.getElementById('modal-fechar').addEventListener('click', fecharModal);
    document.getElementById('modal-overlay').addEventListener('click', (e) => {
        if (e.target.id === 'modal-overlay') fecharModal();
    });
});