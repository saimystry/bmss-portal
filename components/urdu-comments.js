(() => {
    const font = '"Jameel Noori Nastaleeq"';
    const arabic = /\p{Script=Arabic}/u;

    const apply = (element, text) => {
        element.dir = "auto";
        const hasUrdu = arabic.test(text);
        element.classList.toggle("urdu-comment", hasUrdu);
        element.style.fontFamily = hasUrdu ? font + ", sans-serif" : "";
        if (hasUrdu) element.lang = "ur";
        else element.removeAttribute("lang");
    };

    window.BMJSUrduComments = { font, arabic, apply };
})();
