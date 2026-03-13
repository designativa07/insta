const apiUrl = "api.php";
const initialProfiles = Array.isArray(window.initialProfiles) ? window.initialProfiles : [];

let profiles = [...initialProfiles];
let searchTerm = "";
let currentSortMode = localStorage.getItem("profileSortMode") || "stored";
let currentZoom = Number.parseFloat(localStorage.getItem("profileZoom") || "1");
let busy = false;

const contentWrapper = document.getElementById("contentWrapper");
const profileContainer = document.getElementById("profileContainer");
const emptyState = document.getElementById("emptyState");
const resultsSummary = document.getElementById("resultsSummary");
const statusMessage = document.getElementById("statusMessage");
const addForm = document.getElementById("addProfileForm");
const searchInput = document.getElementById("searchInput");
const editModal = document.getElementById("editModal");
const editForm = document.getElementById("editProfileForm");
const pageMeta = document.getElementById("pageMeta");

function processInstagramEmbeds(retries = 6) {
    if (typeof window.instgrm !== "undefined" && window.instgrm.Embeds) {
        window.instgrm.Embeds.process();
        return;
    }

    if (retries > 0) {
        window.setTimeout(() => processInstagramEmbeds(retries - 1), 400);
    }
}

function formatFollowers(value) {
    return new Intl.NumberFormat("pt-BR").format(Number(value) || 0);
}

function formatUpdatedAt(value) {
    if (!value) {
        return "sem data";
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return "sem data";
    }

    return date.toLocaleString("pt-BR");
}

function getLatestUpdate() {
    const timestamps = profiles
        .map((profile) => new Date(profile.updated_at))
        .filter((date) => !Number.isNaN(date.getTime()))
        .map((date) => date.getTime());

    if (timestamps.length === 0) {
        return null;
    }

    return new Date(Math.max(...timestamps));
}

function renderPageMeta() {
    const latestUpdate = getLatestUpdate();
    pageMeta.textContent = latestUpdate
        ? `Base de seguidores atualizada em ${latestUpdate.toLocaleString("pt-BR")}.`
        : "Base de seguidores ainda sem atualização registrada.";
}

function getVisibleProfiles() {
    let visibleProfiles = [...profiles];

    if (currentSortMode === "alphabetical") {
        visibleProfiles.sort((left, right) => left.username.localeCompare(right.username, "pt-BR"));
    } else if (currentSortMode === "followers") {
        visibleProfiles.sort((left, right) => (right.followers || 0) - (left.followers || 0));
    }

    if (!searchTerm) {
        return visibleProfiles;
    }

    const normalizedSearch = searchTerm.toLowerCase();
    return visibleProfiles.filter((profile) =>
        profile.username.toLowerCase().includes(normalizedSearch) ||
        profile.url.toLowerCase().includes(normalizedSearch)
    );
}

function createActionButton(label, className, onClick) {
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = label;
    if (className) {
        button.className = className;
    }
    button.addEventListener("click", onClick);
    return button;
}

function createProfileCard(profile) {
    const article = document.createElement("article");
    article.className = "profile-card";
    article.dataset.username = profile.username;

    const accordion = document.createElement("details");
    accordion.className = "profile-accordion";

    const summary = document.createElement("summary");
    summary.className = "profile-summary";

    const summaryTitle = document.createElement("span");
    summaryTitle.className = "profile-summary-title";
    summaryTitle.textContent = `@${profile.username}`;
    summary.appendChild(summaryTitle);

    accordion.appendChild(summary);

    const accordionContent = document.createElement("div");
    accordionContent.className = "profile-accordion-content";

    const meta = document.createElement("div");
    meta.className = "profile-meta";

    const link = document.createElement("a");
    link.href = profile.url;
    link.target = "_blank";
    link.rel = "noopener noreferrer";
    link.textContent = profile.url;
    meta.appendChild(link);

    const followers = document.createElement("p");
    followers.textContent = `${formatFollowers(profile.followers)} seguidores salvos`;
    meta.appendChild(followers);

    accordionContent.appendChild(meta);
    accordionContent.appendChild(createFollowersPanel(profile));

    const actions = document.createElement("div");
    actions.className = "profile-actions";
    actions.appendChild(createActionButton("Editar", "secondary-button", () => openEditModal(profile)));
    actions.appendChild(createActionButton("Remover", "danger-button", () => deleteProfile(profile.username)));
    accordionContent.appendChild(actions);

    const embedShell = document.createElement("div");
    embedShell.className = "embed-shell";

    const blockquote = document.createElement("blockquote");
    blockquote.className = "instagram-media";
    blockquote.dataset.instgrmPermalink = profile.url;
    blockquote.dataset.instgrmVersion = "14";
    embedShell.appendChild(blockquote);
    article.appendChild(embedShell);

    accordion.appendChild(accordionContent);
    article.appendChild(accordion);

    return article;
}

function createFollowersChart(profile) {
    const svgNamespace = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(svgNamespace, "svg");
    svg.setAttribute("viewBox", "0 0 320 120");
    svg.setAttribute("class", "followers-chart");
    svg.setAttribute("role", "img");
    svg.setAttribute("aria-label", `Histórico de seguidores de ${profile.username}`);

    const history = Array.isArray(profile.followers_history) ? profile.followers_history : [];
    const points = history.map((point) => ({
        followers: Number(point.followers) || 0,
    }));

    if (points.length === 0) {
        return svg;
    }

    const width = 320;
    const height = 120;
    const padding = 12;
    const minFollowers = Math.min(...points.map((point) => point.followers));
    const maxFollowers = Math.max(...points.map((point) => point.followers));
    const range = Math.max(1, maxFollowers - minFollowers);

    const polylinePoints = points.map((point, index) => {
        const x = points.length === 1
            ? width / 2
            : padding + (index * (width - (padding * 2))) / (points.length - 1);
        const y = height - padding - (((point.followers - minFollowers) / range) * (height - (padding * 2)));
        return `${x},${y}`;
    });

    const area = document.createElementNS(svgNamespace, "polygon");
    area.setAttribute("points", [
        `${padding},${height - padding}`,
        ...polylinePoints,
        `${width - padding},${height - padding}`,
    ].join(" "));
    svg.appendChild(area);

    points.forEach((point, index) => {
        const circle = document.createElementNS(svgNamespace, "circle");
        const x = points.length === 1
            ? width / 2
            : padding + (index * (width - (padding * 2))) / (points.length - 1);
        const y = height - padding - (((point.followers - minFollowers) / range) * (height - (padding * 2)));
        circle.setAttribute("cx", String(x));
        circle.setAttribute("cy", String(y));
        circle.setAttribute("r", "4");
        svg.appendChild(circle);
    });

    return svg;
}

function createFollowersPanel(profile) {
    const panel = document.createElement("section");
    panel.className = "followers-panel";

    const title = document.createElement("h3");
    title.textContent = "Histórico de seguidores";
    panel.appendChild(title);

    const summary = document.createElement("p");
    const history = Array.isArray(profile.followers_history) ? profile.followers_history : [];
    const latestPoint = history[history.length - 1];
    summary.textContent = latestPoint
        ? `Último registro: ${formatFollowers(latestPoint.followers)} em ${formatUpdatedAt(latestPoint.captured_at)}`
        : "Sem histórico registrado.";
    panel.appendChild(summary);

    const helper = document.createElement("p");
    helper.textContent = history.length > 1
        ? `${history.length} pontos registrados para evolução do perfil.`
        : "Edite o valor de seguidores ao longo do tempo para montar a evolução.";
    panel.appendChild(helper);

    panel.appendChild(createFollowersChart(profile));

    return panel;
}

function renderProfiles() {
    const visibleProfiles = getVisibleProfiles();
    profileContainer.replaceChildren();
    renderPageMeta();

    if (visibleProfiles.length === 0) {
        emptyState.classList.remove("hidden");
    } else {
        emptyState.classList.add("hidden");
        const fragment = document.createDocumentFragment();
        visibleProfiles.forEach((profile) => {
            fragment.appendChild(createProfileCard(profile));
        });
        profileContainer.appendChild(fragment);
        processInstagramEmbeds();
    }

    resultsSummary.textContent = `${visibleProfiles.length} de ${profiles.length} perfis exibidos.`;
}

function showStatus(message, type = "success") {
    statusMessage.textContent = message;
    statusMessage.className = `status-message ${type} visible`;
}

function clearStatus() {
    statusMessage.textContent = "";
    statusMessage.className = "status-message";
}

function setBusyState(nextState) {
    busy = nextState;
    document.body.classList.toggle("is-busy", busy);

    document.querySelectorAll("button, input").forEach((element) => {
        if (element.id === "searchInput") {
            element.disabled = false;
            return;
        }

        element.disabled = busy;
    });
}

async function requestApi(payload) {
    setBusyState(true);
    clearStatus();

    try {
        const response = await fetch(apiUrl, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            },
            body: new URLSearchParams(payload),
        });

        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.error || "A operação não pôde ser concluída.");
        }

        if (Array.isArray(data.profiles)) {
            profiles = data.profiles;
        }

        if (data.message) {
            showStatus(data.message, "success");
        }

        renderProfiles();
        return data;
    } catch (error) {
        showStatus(error.message || "Erro inesperado.", "error");
        return null;
    } finally {
        setBusyState(false);
    }
}

async function addProfile(event) {
    event.preventDefault();

    const url = document.getElementById("profileUrl").value.trim();
    const followers = document.getElementById("profileFollowers").value.trim();

    const data = await requestApi({
        action: "add",
        url,
        followers,
    });

    if (data) {
        addForm.reset();
        if (currentSortMode !== "stored") {
            renderProfiles();
        }
    }
}

function openEditModal(profile) {
    document.getElementById("editOriginalUsername").value = profile.username;
    document.getElementById("editProfileUrl").value = profile.url;
    document.getElementById("editProfileFollowers").value = profile.followers || 0;

    editModal.classList.remove("hidden");
    editModal.setAttribute("aria-hidden", "false");
}

function closeEditModal() {
    editModal.classList.add("hidden");
    editModal.setAttribute("aria-hidden", "true");
    editForm.reset();
}

async function saveProfileChanges(event) {
    event.preventDefault();

    const data = await requestApi({
        action: "update",
        original_username: document.getElementById("editOriginalUsername").value,
        url: document.getElementById("editProfileUrl").value.trim(),
        followers: document.getElementById("editProfileFollowers").value.trim(),
    });

    if (data) {
        closeEditModal();
    }
}

async function deleteProfile(username) {
    if (!window.confirm(`Deseja remover o perfil @${username}?`)) {
        return;
    }

    await requestApi({
        action: "delete",
        username,
    });
}

async function sortProfiles(sortMode) {
    currentSortMode = sortMode;
    localStorage.setItem("profileSortMode", currentSortMode);

    await requestApi({
        action: "sort",
        sort: sortMode,
    });
}

function updateZoom() {
    if (!Number.isFinite(currentZoom)) {
        currentZoom = 1;
    }

    currentZoom = Math.min(2, Math.max(0.6, Math.round(currentZoom * 10) / 10));
    contentWrapper.style.transform = "";
    contentWrapper.style.transformOrigin = "";
    contentWrapper.style.width = "";
    contentWrapper.style.marginBottom = "";
    contentWrapper.style.marginLeft = "";
    contentWrapper.style.marginRight = "";
    contentWrapper.style.maxWidth = "";

    if (typeof CSS !== "undefined" && CSS.supports("zoom", "1")) {
        contentWrapper.style.zoom = String(currentZoom);
        if (currentZoom > 1) {
            contentWrapper.style.width = `${100 / currentZoom}%`;
            contentWrapper.style.marginLeft = "auto";
            contentWrapper.style.marginRight = "auto";
        }
    } else {
        contentWrapper.style.zoom = "";
        contentWrapper.style.transform = `scale(${currentZoom})`;
        contentWrapper.style.transformOrigin = "top center";
        if (currentZoom > 1) {
            contentWrapper.style.width = `${100 / currentZoom}%`;
            contentWrapper.style.marginLeft = "auto";
            contentWrapper.style.marginRight = "auto";
        }
        contentWrapper.style.marginBottom = currentZoom > 1 ? `${(currentZoom - 1) * 320}px` : "0";
    }

    localStorage.setItem("profileZoom", String(currentZoom));
}

function zoomIn() {
    currentZoom += 0.1;
    updateZoom();
}

function zoomOut() {
    currentZoom -= 0.1;
    updateZoom();
}

addForm.addEventListener("submit", addProfile);
searchInput.addEventListener("input", (event) => {
    searchTerm = event.target.value.trim();
    renderProfiles();
});
editForm.addEventListener("submit", saveProfileChanges);

document.querySelectorAll("[data-sort]").forEach((button) => {
    button.addEventListener("click", () => {
        sortProfiles(button.dataset.sort);
    });
});

document.getElementById("closeModalButton").addEventListener("click", closeEditModal);
document.getElementById("zoomInButton").addEventListener("click", zoomIn);
document.getElementById("zoomOutButton").addEventListener("click", zoomOut);

editModal.addEventListener("click", (event) => {
    if (event.target === editModal) {
        closeEditModal();
    }
});

window.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !editModal.classList.contains("hidden")) {
        closeEditModal();
    }
});

renderProfiles();
updateZoom();
