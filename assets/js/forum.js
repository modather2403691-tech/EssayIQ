document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("searchPosts");
    const filter = document.getElementById("postFilter");
    const posts = document.querySelectorAll(".forum-post");
    const forumMenu = document.querySelector(".forum-menu");

    function filterPosts() {
        const search = searchInput
            ? searchInput.value.toLowerCase().trim()
            : "";

        const selectedType = filter ? filter.value : "all";

        posts.forEach(function (post) {
            const matchesSearch = post.textContent
                .toLowerCase()
                .includes(search);

            const matchesType =
                selectedType === "all" ||
                post.dataset.type === selectedType;

            post.style.display =
                matchesSearch && matchesType ? "" : "none";
        });
    }

    if (searchInput) {
        searchInput.addEventListener("input", filterPosts);
    }

    if (filter) {
        filter.addEventListener("change", filterPosts);
    }

    if (forumMenu && window.matchMedia) {
        const instructorNavbar = document.querySelector(".forum-navbar-instructor");
        const compactBreakpoint = instructorNavbar ? 1250 : 700;
        const compactLayout = window.matchMedia(`(max-width: ${compactBreakpoint}px)`);
        const syncMenuLayout = function () {
            forumMenu.open = !compactLayout.matches;
        };

        syncMenuLayout();
        if (compactLayout.addEventListener) {
            compactLayout.addEventListener("change", syncMenuLayout);
        } else {
            compactLayout.addListener(syncMenuLayout);
        }
    }
});