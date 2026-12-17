document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("searchPosts");
    const filter = document.getElementById("postFilter");
    const posts = document.querySelectorAll(".forum-post");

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
});