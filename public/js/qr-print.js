const printCard = document.querySelector('[data-print-card]');

if (printCard) {
    printCard.hidden = false;
    printCard.addEventListener('click', () => window.print());
}
