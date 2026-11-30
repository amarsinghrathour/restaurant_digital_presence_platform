const search = document.querySelector('[data-search]');
if (search) {
    const categories = document.querySelectorAll('[data-category]');
    const empty = document.querySelector('[data-empty]');
    document.querySelector('[data-search-label]').hidden = false;

    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        let hasResults = false;
        for (const category of categories) {
            const dishes = [...category.querySelectorAll('[data-dish]')];
            for (const dish of dishes) {
                dish.hidden = !dish.textContent.toLocaleLowerCase().includes(query);
            }
            category.hidden = dishes.every(dish => dish.hidden);
            document.querySelector(`[href="#${category.id}"]`).hidden = category.hidden;
            hasResults ||= !category.hidden;
        }
        empty.hidden = hasResults;
    });
}
