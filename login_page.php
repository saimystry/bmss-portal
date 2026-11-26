<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Sign in</title>
    
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            background-color: #EFEBE9;
            /* Elegant, subtle background pattern for large screens */
            background-image: 
                radial-gradient(circle at 10% 10%, rgba(73, 52, 107, 0.03) 0%, transparent 40%),
                radial-gradient(circle at 90% 90%, rgba(77, 86, 163, 0.04) 0%, transparent 40%),
                url("data:image/svg+xml,%3Csvg width='80' height='80' viewBox='0 0 80 80' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%238b0000' fill-opacity='0.015'%3E%3Cpath d='M40 38v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-34V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 38v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden; /* Prevent scrolling for a true app feel */
        }

        /* Enforce desktop layout structure */
        .desktop-container {
            width: 100%;
            max-width: 1200px;
            height: 720px; /* Fixed generous height */
            display: flex;
        }

        .desktop-container > div:first-child { width: 42%; }
        .desktop-container > div:last-child { width: 58%; }

        @media (max-width: 850px) {
            body {
                align-items: flex-start;
                overflow-y: auto;
                padding: 1rem;
            }
            .desktop-container {
                height: auto;
                min-height: calc(100vh - 2rem);
                flex-direction: column;
                border-radius: 1.5rem;
            }
            .desktop-container > div:first-child {
                width: 100%;
                min-height: 190px;
                padding: 2rem;
            }
            .desktop-container > div:last-child {
                width: 100%;
                flex: 1;
                padding: 2.5rem 2rem;
            }
        }

        @media (max-width: 420px) {
            body { padding: 0.5rem; }
            .desktop-container {
                min-height: calc(100vh - 1rem);
                border-radius: 1rem;
            }
            .desktop-container > div:first-child { min-height: 160px; }
            .desktop-container > div:last-child { padding: 2rem 1.25rem; }
        }

        /* Large, smooth inputs */
        .input-group { position: relative; }
        
        .input-peer {
            background-color: #FFFFFF;
            border: 2px solid #EAE5E4;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .input-peer:focus {
            border-color: #453064;
            box-shadow: 0 0 0 4px rgba(73, 52, 107, 0.08);
        }

        .input-icon { transition: color 0.3s ease; }
        .input-peer:focus ~ .icon-container .input-icon { color: #453064; }

        /* Premium Button */
        .btn-primary {
            background: linear-gradient(135deg, #4d56a3 0%, #3e2c5e 100%);
            background-size: 200% auto;
            transition: all 0.4s ease;
        }

        .btn-primary:hover {
            background-position: right center;
            box-shadow: 0 12px 30px -8px rgba(73, 52, 107, 0.5);
            transform: translateY(-2px);
        }

        .btn-primary:active {
            transform: translateY(1px);
            box-shadow: 0 6px 15px -5px rgba(73, 52, 107, 0.4);
        }

        /* Custom Checkbox */
        .custom-checkbox input:checked + div {
            background-color: #453064;
            border-color: #453064;
        }
        .custom-checkbox input:checked + div svg {
            opacity: 1;
            transform: scale(1);
        }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>

<body class="text-surface-dark selection:bg-brand-700 selection:text-white antialiased p-8">

    <!-- Fixed Desktop Container -->
    <main class="desktop-container bg-white/95 backdrop-blur-xl rounded-[2.5rem] shadow-desktop-premium overflow-hidden border border-white opacity-0 animate-fade-in-up relative z-10">
        
        <!-- Left Panel: Fixed 42% width for branding -->
        <div class="w-[42%] relative overflow-hidden bg-brand-900 flex flex-col justify-between p-16 text-white shrink-0">
            
            <!-- Rich Gradient Background -->
            <div class="absolute inset-0 bg-gradient-to-br from-brand-600 via-brand-800 to-brand-900 opacity-90"></div>
            
            <!-- Decorative Abstract SVGs for Desktop -->
            <svg class="absolute top-[-10%] right-[-10%] w-[500px] h-[500px] opacity-10 animate-float-slow pointer-events-none" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
                <path fill="#FFFFFF" d="M42.7,-73.4C55.9,-65.8,67.6,-54.6,76.5,-41.2C85.4,-27.8,91.5,-12.3,91.1,3.1C90.8,18.5,84.1,33.8,74.1,46.5C64.1,59.2,50.8,69.4,35.8,76.3C20.8,83.2,4.1,86.8,-11.9,85.1C-27.9,83.4,-43.3,76.4,-56.3,66.1C-69.3,55.8,-79.9,42.2,-85.4,26.7C-90.9,11.2,-91.3,-6.2,-86.1,-21.9C-80.9,-37.6,-70.1,-51.6,-56.3,-60.8C-42.5,-70,-25.8,-74.4,-10.1,-74.8C5.6,-75.2,29.5,-81,42.7,-73.4Z" transform="translate(100 100)" />
            </svg>
            <svg class="absolute bottom-[-15%] left-[-15%] w-[400px] h-[400px] opacity-[0.07] animate-float-delayed pointer-events-none" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
                <path fill="#FFFFFF" d="M47.7,-68.8C61.4,-60.5,71.8,-46.8,78.6,-31.4C85.4,-16,88.6,1.1,84.1,16.4C79.6,31.7,67.4,45.2,53.2,55.5C39,65.8,22.8,72.9,6,68.9C-10.8,64.9,-27,49.8,-41.8,38.1C-56.6,26.4,-70,18.1,-76.3,5.1C-82.6,-7.9,-81.8,-25.6,-73.4,-39.8C-65,-54,-49,-64.7,-33.5,-71.4C-18,-78.1,-3,-80.8,12.5,-80C28,-79.2,43.5,-74.9,47.7,-68.8Z" transform="translate(100 100)" />
            </svg>

            <!-- Top Header -->
            <div class="relative z-10 flex items-center gap-5">
                <div class="w-16 h-16 bg-white/10 backdrop-blur-md border border-white/20 rounded-2xl flex items-center justify-center shadow-2xl">
                    <img src="img/logo.png?v=bmss-westridge" alt="" class="h-full w-full rounded-xl bg-white p-2 object-contain">
                </div>
                <div>
                    <h2 class="font-heading font-extrabold text-2xl tracking-wide text-white">Benchmark School System</h2>
                    <p class="text-brand-100/90 text-sm font-semibold tracking-widest uppercase mt-1">Westridge Campus</p>
                </div>
            </div>
            
            <!-- Middle Hero Content -->
            <div class="relative z-10 space-y-6">
                <h1 class="text-5xl font-heading font-extrabold text-white leading-[1.1]">
                    Result <br>
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-brand-100 to-white/60">Management</span>
                </h1>
                <p class="text-brand-50/80 text-base leading-relaxed max-w-[320px] font-medium">
                    Secure, high-performance access to student academic records, grading tools, and comprehensive analytics.
                </p>
            </div>

            <!-- Bottom Info -->
            <div class="relative z-10 pt-8 border-t border-white/10 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="flex -space-x-3">
                        <div class="w-10 h-10 rounded-full bg-white/10 border-2 border-brand-900 flex items-center justify-center backdrop-blur-md z-10">
                            <i class="fa-solid fa-shield-halved text-sm"></i>
                        </div>
                        <div class="w-10 h-10 rounded-full bg-brand-600 border-2 border-brand-900 flex items-center justify-center shadow-lg z-20">
                            <i class="fa-solid fa-lock text-sm"></i>
                        </div>
                    </div>
                    <span class="text-sm text-brand-100 font-semibold tracking-wide">Protected access</span>
                </div>
                <span class="text-xs text-brand-100/50 font-bold tracking-widest uppercase">Version 2.4</span>
            </div>
        </div>

        <!-- Right Panel: Fixed 58% width for the Form -->
        <div class="w-[58%] px-20 py-16 flex flex-col justify-center relative bg-white shrink-0">
            
            <div class="max-w-md w-full mx-auto">
                <!-- Form Header -->
                <div class="mb-12">
                    <h2 class="text-4xl font-heading font-extrabold text-surface-dark mb-3 tracking-tight">Welcome Back</h2>
                    <p class="text-surface-muted text-base font-medium">Please enter your authorized credentials to continue.</p>
                </div>

                <!-- Dynamic Alert Box -->
                <div id="alertBox" class="hidden mb-8 p-4 rounded-2xl text-sm flex items-start gap-4 border transition-all duration-300">
                    <div class="mt-0.5 shrink-0">
                        <i id="alertIcon" class="text-xl"></i>
                    </div>
                    <div class="flex-1">
                        <h4 id="alertTitle" class="font-bold text-base mb-1"></h4>
                        <p id="alertMessage" class="opacity-90 leading-relaxed"></p>
                    </div>
                </div>

                <!-- Desktop Form -->
                <form id="loginForm" class="space-y-7" novalidate>
                    
                    <!-- Username Input -->
                    <div class="space-y-2.5">
                        <label for="username" class="block text-sm font-bold text-surface-muted uppercase tracking-wider ml-1">
                            Username / Teacher ID
                        </label>
                        <div class="input-group">
                            <input type="text" id="username" name="username" required 
                                class="input-peer w-full py-4 pl-14 pr-5 rounded-2xl text-surface-dark text-base placeholder-gray-400 focus:outline-none"
                                placeholder="e.g. TR-2024-045">
                            
                            <div class="icon-container absolute inset-y-0 left-0 pl-5 flex items-center pointer-events-none">
                                <i class="fa-regular fa-user input-icon text-gray-400 text-xl"></i>
                            </div>
                        </div>
                        <p id="usernameError" class="text-sm text-brand-700 hidden mt-2 ml-1 font-medium">
                            <i class="fa-solid fa-circle-exclamation mr-1.5"></i> Username is required.
                        </p>
                    </div>

                    <!-- Password Input -->
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between ml-1 mb-1">
                            <label for="password" class="block text-sm font-bold text-surface-muted uppercase tracking-wider">
                                Password
                            </label>
                            <button type="button" id="forgotPasswordBtn" class="text-sm font-bold text-brand-700 hover:text-brand-500 transition-colors focus:outline-none focus:underline">
                                Forgot Password?
                            </button>
                        </div>
                        <div class="input-group relative">
                            <input type="password" id="password" name="password" required 
                                class="input-peer w-full py-4 pl-14 pr-14 rounded-2xl text-surface-dark text-base placeholder-gray-400 focus:outline-none"
                                placeholder="••••••••••••">
                            
                            <div class="icon-container absolute inset-y-0 left-0 pl-5 flex items-center pointer-events-none">
                                <i class="fa-solid fa-lock input-icon text-gray-400 text-xl"></i>
                            </div>

                            <button type="button" id="togglePassword" class="absolute inset-y-0 right-0 pr-5 flex items-center text-gray-400 hover:text-surface-dark transition-colors focus:outline-none" aria-label="Toggle Password">
                                <i id="toggleIcon" class="fa-regular fa-eye text-xl"></i>
                            </button>
                        </div>
                        <p id="passwordError" class="text-sm text-brand-700 hidden mt-2 ml-1 font-medium">
                            <i class="fa-solid fa-circle-exclamation mr-1.5"></i> Password is required.
                        </p>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" id="submitBtn" class="btn-primary w-full py-4 rounded-2xl text-white font-bold text-lg tracking-wide flex items-center justify-center gap-3 focus:outline-none focus:ring-4 focus:ring-brand-700/30 overflow-hidden relative group mt-2">
                        <span id="btnText" class="relative z-10 flex items-center gap-3">
                            Authenticate & Enter <i id="btnIcon" class="fa-solid fa-arrow-right-to-bracket text-base transition-transform group-hover:translate-x-1.5"></i>
                        </span>
                        <i id="btnSpinner" class="fa-solid fa-circle-notch fa-spin hidden text-xl relative z-10"></i>
                    </button>
                </form>

                <!-- Footer Help -->
                <div class="mt-12 pt-8 border-t border-gray-100 text-center">
                    <p class="text-sm text-surface-muted font-medium">
                        Experiencing login issues? <button type="button" id="supportBtn" class="text-brand-700 font-bold hover:text-brand-500 hover:underline transition-all ml-1">Contact Campus IT Support</button>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Support Modal (Desktop Optimized) -->
    <div id="supportModal" class="fixed inset-0 z-50 flex items-center justify-center opacity-0 pointer-events-none transition-all duration-300" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-surface-dark/60 backdrop-blur-sm transition-opacity" id="modalBackdrop"></div>
        
        <!-- Modal Content -->
        <div class="bg-white rounded-[2rem] max-w-lg w-full shadow-2xl relative z-10 transform scale-95 opacity-0 transition-all duration-300 overflow-hidden" id="modalContent">
            
            <div class="h-28 bg-gradient-to-r from-brand-800 to-brand-600 relative overflow-hidden">
                <!-- Abstract BG for modal -->
                <svg class="absolute inset-0 w-full h-full opacity-20" viewBox="0 0 100 100" preserveAspectRatio="none">
                    <path fill="#fff" d="M0 100 C 20 0 50 0 100 100 Z"/>
                </svg>
                <div class="absolute -bottom-10 left-8 w-24 h-24 bg-white rounded-2xl flex items-center justify-center shadow-xl border-4 border-white">
                    <i class="fa-solid fa-headset text-4xl text-brand-700"></i>
                </div>
                <button type="button" id="closeModalBtn" class="absolute top-5 right-5 text-white/80 hover:text-white bg-black/10 hover:bg-black/20 w-10 h-10 rounded-full flex items-center justify-center transition-colors focus:outline-none">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <div class="pt-16 px-10 pb-10">
                <h3 id="modal-title" class="text-3xl font-heading font-extrabold text-surface-dark mb-3">IT Assistance</h3>
                <p class="text-base text-surface-muted leading-relaxed mb-8">
                    For security compliance regarding student data, password resets and account unlocking must be performed directly by the campus administration.
                </p>
                
                <div class="bg-brand-50 p-6 rounded-2xl border border-brand-100 space-y-4 mb-8">
                    <div class="flex items-center gap-4 text-brand-900 font-semibold text-base">
                        <div class="w-10 h-10 rounded-full bg-brand-100 flex items-center justify-center text-brand-700 shrink-0"><i class="fa-solid fa-building"></i></div>
                        <span>IT Desk, ICT Lab, 1st Floor<br>Benchmark Junior School, GT Road Campus</span>
                    </div>
                    <div class="flex items-center gap-4 text-brand-900 font-semibold text-base">
                        <div class="w-10 h-10 rounded-full bg-brand-100 flex items-center justify-center text-brand-700 shrink-0"><i class="fa-solid fa-envelope"></i></div>
                        <a href="mailto:m.saim.j03@gmail.com" class="min-w-0 break-all hover:underline">m.saim.j03@gmail.com</a>
                    </div>
                    <div class="flex items-center gap-4 text-brand-900 font-semibold text-base">
                        <div class="w-10 h-10 rounded-full bg-brand-100 flex items-center justify-center text-brand-700 shrink-0"><i class="fa-solid fa-phone"></i></div>
                        <span>Internal: 107<br>External: <a href="tel:+923308917277" class="hover:underline">+92 330 8917277</a></span>
                    </div>
                </div>
                
                <button type="button" id="dismissModalBtn" class="w-full py-4 bg-gray-100 text-surface-dark font-bold rounded-2xl text-base hover:bg-gray-200 transition-colors focus:outline-none focus:ring-2 focus:ring-gray-300">
                    Acknowledge & Close
                </button>
            </div>
        </div>
    </div>

    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const loginForm = document.getElementById('loginForm');
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            const usernameError = document.getElementById('usernameError');
            const passwordError = document.getElementById('passwordError');
            
            const togglePasswordBtn = document.getElementById('togglePassword');
            const toggleIcon = document.getElementById('toggleIcon');
            
            const submitBtn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const btnSpinner = document.getElementById('btnSpinner');
            
            const alertBox = document.getElementById('alertBox');
            const alertIcon = document.getElementById('alertIcon');
            const alertTitle = document.getElementById('alertTitle');
            const alertMessage = document.getElementById('alertMessage');

            const supportModal = document.getElementById('supportModal');
            const modalContent = document.getElementById('modalContent');
            const modalBackdrop = document.getElementById('modalBackdrop');
            const triggers = [document.getElementById('forgotPasswordBtn'), document.getElementById('supportBtn')];
            const closers = [document.getElementById('closeModalBtn'), document.getElementById('dismissModalBtn'), modalBackdrop];

            // Password Visibility Toggle
            togglePasswordBtn.addEventListener('click', () => {
                const isPassword = passwordInput.type === 'password';
                passwordInput.type = isPassword ? 'text' : 'password';
                
                toggleIcon.classList.add('opacity-0', 'scale-50');
                setTimeout(() => {
                    toggleIcon.className = isPassword ? 'fa-solid fa-eye-slash text-xl opacity-100 scale-100 transition-all' : 'fa-regular fa-eye text-xl opacity-100 scale-100 transition-all';
                }, 150);
            });

            // Modal Handlers
            const openModal = () => {
                supportModal.classList.remove('opacity-0', 'pointer-events-none');
                setTimeout(() => {
                    modalContent.classList.remove('scale-95', 'opacity-0');
                    modalContent.classList.add('scale-100', 'opacity-100');
                }, 10);
            };

            const closeModal = () => {
                modalContent.classList.remove('scale-100', 'opacity-100');
                modalContent.classList.add('scale-95', 'opacity-0');
                setTimeout(() => {
                    supportModal.classList.add('opacity-0', 'pointer-events-none');
                }, 300);
            };

            triggers.forEach(btn => btn?.addEventListener('click', openModal));
            closers.forEach(btn => btn?.addEventListener('click', closeModal));

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !supportModal.classList.contains('opacity-0')) {
                    closeModal();
                }
            });

            // Alert UI Logic
            const showAlert = (title, message, type = 'error') => {
                alertBox.className = `mb-8 p-5 rounded-2xl text-sm flex items-start gap-4 border transition-all duration-300 animate-fade-in-up`;
                
                if (type === 'success') {
                    alertBox.classList.add('bg-emerald-50', 'border-emerald-200', 'text-emerald-800');
                    alertIcon.className = 'fa-solid fa-circle-check text-emerald-600 text-2xl';
                    alertTitle.classList.add('text-emerald-900');
                } else {
                    alertBox.classList.add('bg-brand-50', 'border-brand-100', 'text-brand-800');
                    alertIcon.className = 'fa-solid fa-triangle-exclamation text-brand-700 text-2xl';
                    alertTitle.classList.add('text-brand-900');
                }

                alertTitle.textContent = title;
                alertMessage.textContent = message;
                alertBox.classList.remove('hidden');
            };

            const hideAlert = () => {
                alertBox.classList.add('hidden');
            };

            // Input Event Listeners for Validation clearing
            const clearError = (inputEl, errorEl) => {
                inputEl.addEventListener('input', () => {
                    errorEl.classList.add('hidden');
                    inputEl.classList.remove('border-brand-700');
                    hideAlert();
                });
            };

            clearError(usernameInput, usernameError);
            clearError(passwordInput, passwordError);

            const setLoading = loading => {
                submitBtn.disabled = loading;
                submitBtn.classList.toggle('opacity-90', loading);
                submitBtn.classList.toggle('cursor-not-allowed', loading);
                btnText.innerHTML = loading
                    ? 'Authenticating securely...'
                    : 'Authenticate & Enter <i id="btnIcon" class="fa-solid fa-arrow-right-to-bracket text-base transition-transform group-hover:translate-x-1.5"></i>';
                btnSpinner.classList.toggle('hidden', !loading);
            };

            const signIn = async (username, password) => {
                const tokenResponse = await fetch('api.php?path=auth/csrf', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                });
                const tokenData = await tokenResponse.json();
                if (!tokenResponse.ok || typeof tokenData.csrf_token !== 'string') {
                    throw new Error(tokenData.error || 'Unable to start a secure sign-in session.');
                }

                const response = await fetch('api.php?path=auth/login', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': tokenData.csrf_token
                    },
                    body: JSON.stringify({ username, password })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || 'Sign-in failed.');

                const destinations = {
                    teacher: 'dashboard.php',
                    admin: 'admin-dashboard.php',
                    super_admin: 'superadmin-dashboard.php',
                    principal: 'campus-workspace.php',
                    curriculum_team: 'campus-workspace.php',
                    accounts: 'campus-workspace.php',
                    hr: 'hr-staff.php',
                    admission_officer: 'campus-workspace.php'
                };
                const destination = data.user?.must_change_password
                    ? 'password-change.php'
                    : destinations[data.user?.role];
                if (!destination) throw new Error('Your account has an unsupported role. Contact the system administrator.');
                window.location.assign(destination);
            };

            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                hideAlert();

                let isValid = true;
                const usernameVal = usernameInput.value.trim();
                const passwordVal = passwordInput.value;

                if (!usernameVal) {
                    usernameError.classList.remove('hidden');
                    usernameInput.classList.add('border-brand-700');
                    isValid = false;
                }

                if (!passwordVal) {
                    passwordError.classList.remove('hidden');
                    passwordInput.classList.add('border-brand-700');
                    isValid = false;
                }

                if (!isValid) {
                    loginForm.classList.add('animate-shake');
                    setTimeout(() => loginForm.classList.remove('animate-shake'), 500);
                    return;
                }

                setLoading(true);
                try {
                    await signIn(usernameVal, passwordVal);
                } catch (error) {
                    showAlert('Authentication failed', error instanceof Error ? error.message : 'Sign-in could not be completed.');
                    loginForm.classList.add('animate-shake');
                    setTimeout(() => loginForm.classList.remove('animate-shake'), 500);
                    passwordInput.value = '';
                } finally {
                    setLoading(false);
                }
            });
        });
    </script>
</body>
</html>
