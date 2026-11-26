module.exports = {
    content: ["./*.php", "./components/*.{js,html}"],
    theme: {
        extend: {
            fontFamily: {
                sans: ["Inter", "sans-serif"],
                heading: ["Outfit", "sans-serif"]
            },
            colors: {
                bmjs: {
                    maroon: "#49346b",
                    accent: "#4d56a3",
                    bg: "#f6f5fa",
                    text: "#28223a",
                    muted: "#665f76",
                    border: "rgba(73, 52, 107, 0.08)"
                },
                brand: {
                    900: "#29203e",
                    800: "#49346b",
                    700: "#453064",
                    600: "#4d56a3",
                    500: "#626dba",
                    100: "#ececff",
                    50: "#f3f2fc"
                },
                surface: {
                    dark: "#201a2e",
                    muted: "#615b70",
                    light: "#f5f3f9"
                }
            },
            boxShadow: {
                premium: "0 10px 40px -10px rgba(73, 52, 107, 0.08), 0 4px 12px -4px rgba(0, 0, 0, 0.03)",
                "desktop-premium": "0 30px 60px -15px rgba(73, 52, 107, 0.12), 0 0 30px 0 rgba(0,0,0, 0.03)",
                "input-focus": "0 0 0 4px rgba(73, 52, 107, 0.08), inset 0 2px 4px 0 rgba(0, 0, 0, 0.02)"
            },
            animation: {
                "fade-in-up": "fadeInUp 1s cubic-bezier(0.16, 1, 0.3, 1) forwards",
                "float-slow": "float 8s ease-in-out infinite",
                "float-delayed": "float 8s ease-in-out 4s infinite",
                shake: "shake 0.5s cubic-bezier(.36,.07,.19,.97) both"
            },
            keyframes: {
                fadeInUp: {
                    "0%": { opacity: "0", transform: "translateY(30px)" },
                    "100%": { opacity: "1", transform: "translateY(0)" }
                },
                float: {
                    "0%, 100%": { transform: "translateY(0) rotate(0deg)" },
                    "50%": { transform: "translateY(-15px) rotate(2deg)" }
                },
                shake: {
                    "10%, 90%": { transform: "translate3d(-2px, 0, 0)" },
                    "20%, 80%": { transform: "translate3d(4px, 0, 0)" },
                    "30%, 50%, 70%": { transform: "translate3d(-6px, 0, 0)" },
                    "40%, 60%": { transform: "translate3d(6px, 0, 0)" }
                }
            }
        }
    },
    plugins: []
};
