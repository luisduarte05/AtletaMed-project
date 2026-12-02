// Verifica se o seletor existe na página atual
const langSelector = document.getElementById('language-select');

// Função para carregar as traduções
async function updateLanguage(lang) {
  try {
    // Garante que o caminho para o JSON está correto (ajusta se estiver noutra pasta)
    const response = await fetch('traducoes.json');
    const translations = await response.json();

    document.querySelectorAll('[data-i18n]').forEach(el => {
      const key = el.getAttribute('data-i18n');
      
      if (translations[lang] && translations[lang][key]) {
        const translatedText = translations[lang][key];

        // Se for um Input ou Textarea, temos de tratar de forma diferente (value vs placeholder)
        if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
            if (el.type === 'submit' || el.type === 'button') {
                el.value = translatedText; // Muda o texto do botão
            } else {
                el.placeholder = translatedText; // Muda o placeholder (ex: email, pass)
            }
        } 
        // NOVA REGRA: Se for um Optgroup (Menu dropdown com categorias)
        else if (el.tagName === 'OPTGROUP') {
            el.label = translatedText; // Muda apenas o título do grupo para não apagar as options lá dentro!
        }
        // Para Selects (Options) e texto normal (Span, Div, H1, A, etc)
        else {
            if (translatedText.includes('<br>')) {
              el.innerHTML = translatedText;
            } else {
              el.textContent = translatedText;
            }
        }
      }
    });

    // Guarda a preferência do utilizador no browser
    localStorage.setItem('preferredLang', lang);
    
    // Atualiza o valor do seletor visualmente, se ele existir na página
    if (langSelector) {
        langSelector.value = lang;
    }
  } catch (error) {
    console.error("Erro ao carregar o ficheiro de idiomas:", error);
  }
}

// Evento de mudança no select (só adiciona se o select existir na página)
if (langSelector) {
    langSelector.addEventListener('change', (e) => {
      updateLanguage(e.target.value);
    });
}

// Ao carregar a página, verifica se já existe uma língua guardada
window.addEventListener('DOMContentLoaded', () => {
  const savedLang = localStorage.getItem('preferredLang') || 'pt';
  updateLanguage(savedLang);
});