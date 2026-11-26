(() => {
    const createField = () => {
        const label = document.createElement("label");
        label.className = "block text-sm font-semibold";
        label.append("Receipt attachment (optional)");
        const input = document.createElement("input");
        input.type = "file";
        input.accept = ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png";
        input.className = "mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2 font-normal";
        label.append(input);
        const help = document.createElement("span");
        help.className = "mt-1 block text-xs font-normal text-bmjs-muted";
        help.textContent = "PDF, JPEG or PNG, up to 3 MB.";
        label.append(help);
        const encode = () => {
            const file = input.files[0];
            if (!file) return null;
            if (file.size > 3 * 1024 * 1024) throw new Error("Choose a receipt up to 3 MB.");
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.addEventListener("load", () => resolve(String(reader.result).split(",")[1]), { once:true });
                reader.addEventListener("error", () => reject(new Error("The receipt could not be read.")), { once:true });
                reader.readAsDataURL(file);
            });
        };
        return { label, encode };
    };
    const link = (area, voucher, payment) => {
        const result = document.createElement("a");
        result.className = "ml-2 font-semibold text-bmjs-maroon underline";
        result.textContent = "Download receipt";
        result.href = `api.php?path=${area}/${voucher}/receipt/${payment}`;
        return result;
    };
    window.BmssReceipt = { createField, link };
})();
