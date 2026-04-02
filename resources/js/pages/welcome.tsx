import { type SharedData } from '@/types';
import { Head, Link, usePage, useForm, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Eye, EyeOff, Lock, User, Crown, Mail } from 'lucide-react';

interface LoginForm {
    name: string;
    password: string;
    remember: boolean;
    [key: string]: any;
}

interface RegisterForm {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    [key: string]: any;
}

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const [showPassword, setShowPassword] = useState(false);
    const [showRegisterModal, setShowRegisterModal] = useState(false);
    const [showRegisterPassword, setShowRegisterPassword] = useState(false);
    const [showRegisterPasswordConfirm, setShowRegisterPasswordConfirm] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        name: '',
        password: '',
        remember: false,
    });

    const {
        data: registerData,
        setData: setRegisterData,
        post: postRegister,
        processing: registerProcessing,
        errors: registerErrors,
        reset: resetRegister
    } = useForm<RegisterForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    // Если пользователь авторизован, перенаправляем в /games
    useEffect(() => {
        if (auth.user) {
            router.visit('/games');
        }
    }, [auth.user]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    const submitRegister = (e: React.FormEvent) => {
        e.preventDefault();
        postRegister(route('register'), {
            onSuccess: () => {
                resetRegister();
                setShowRegisterModal(false);
            },
            onFinish: () => resetRegister('password', 'password_confirmation'),
        });
    };

    const handleGoogleLogin = () => {
        window.location.href = route('auth.google');
    };

    return (
        <>
            <Head title="Mafia - Игра начинается (В разработке)" />

            <div className="min-h-screen bg-gradient-to-br from-black via-gray-900 to-red-950 text-white flex items-center justify-center p-6">
                <div className="w-full max-w-6xl flex items-center justify-between gap-12">

                    {/* Left Side - Branding */}
                    <div className="flex-1 max-w-lg">
                        <div className="space-y-8">
                            {/* Logo/Title */}
                            <div className="space-y-4">
                                <div className="flex items-center gap-3 mb-6">
                                    <div className="w-12 h-12 bg-gradient-to-br from-red-600 to-red-800 rounded-lg flex items-center justify-center shadow-lg">
                                        <Crown className="w-7 h-7 text-yellow-400" />
                                    </div>
                                    <h1 className="text-5xl font-bold text-transparent bg-clip-text bg-gradient-to-r from-red-400 via-red-300 to-yellow-400">
                                        Mafia
                                    </h1>
                                </div>

                                <h2 className="text-2xl font-semibold text-gray-100 leading-tight">
                                    Добро пожаловать в мир теней
                                </h2>

                                <p className="text-lg text-gray-300 leading-relaxed">
                                    Присоединяйтесь к легендарной игре, где каждое слово имеет значение,
                                    а каждое решение может стать последним. Станьте частью семьи или
                                    защитите город от мафии.
                                </p>
                            </div>

                            {/* Features */}
                            <div className="space-y-4">
                                <div className="flex items-center gap-3 text-gray-300">
                                    <div className="w-2 h-2 bg-red-500 rounded-full"></div>
                                    <span>Онлайн игры в реальном времени</span>
                                </div>
                                <div className="flex items-center gap-3 text-gray-300">
                                    <div className="w-2 h-2 bg-red-500 rounded-full"></div>
                                    <span>Множество ролей и стратегий</span>
                                </div>
                                <div className="flex items-center gap-3 text-gray-300">
                                    <div className="w-2 h-2 bg-red-500 rounded-full"></div>
                                    <span>Игра с друзьями и незнакомцами</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Right Side - Login Form */}
                    <div className="w-full max-w-md">
                        <Card className="bg-black/40 backdrop-blur-sm border-red-800/50 shadow-2xl">
                            <CardHeader className="space-y-4 pb-6">
                                <CardTitle className="text-2xl font-bold text-center text-gray-100">
                                    Вход в игру
                                </CardTitle>
                                <p className="text-center text-gray-400 text-sm">
                                    Введите ваши данные для входа
                                </p>
                            </CardHeader>

                            <CardContent className="space-y-6">
                                <form onSubmit={submit} className="space-y-4">
                                    {/* name Field */}
                                    <div className="space-y-2">
                                        <label htmlFor="name" className="text-sm font-medium text-gray-300">
                                            Имя пользователя
                                        </label>
                                        <div className="relative">
                                            <User className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                            <Input
                                                id="name"
                                                type="text"
                                                value={data.name}
                                                onChange={(e) => setData('name', e.target.value)}
                                                className="pl-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                                placeholder="name"
                                                required
                                            />
                                        </div>
                                        {errors.name && (
                                            <p className="text-red-400 text-sm">{errors.name}</p>
                                        )}
                                    </div>

                                    {/* Password Field */}
                                    <div className="space-y-2">
                                        <label htmlFor="password" className="text-sm font-medium text-gray-300">
                                            Пароль
                                        </label>
                                        <div className="relative">
                                            <Lock className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                            <Input
                                                id="password"
                                                type={showPassword ? "text" : "password"}
                                                value={data.password}
                                                onChange={(e) => setData('password', e.target.value)}
                                                className="pl-10 pr-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                                placeholder="••••••••"
                                                required
                                            />
                                            <button
                                                type="button"
                                                onClick={() => setShowPassword(!showPassword)}
                                                className="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-500 hover:text-gray-300"
                                            >
                                                {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                            </button>
                                        </div>
                                        {errors.password && (
                                            <p className="text-red-400 text-sm">{errors.password}</p>
                                        )}
                                    </div>

                                    {/* Remember Me */}
                                    <div className="flex items-center space-x-2">
                                        <input
                                            id="remember"
                                            type="checkbox"
                                            checked={data.remember}
                                            onChange={(e) => setData('remember', e.target.checked)}
                                            className="rounded border-gray-700 bg-gray-900/50 text-red-600 focus:ring-red-500"
                                        />
                                        <label htmlFor="remember" className="text-sm text-gray-300">
                                            Запомнить меня
                                        </label>
                                    </div>

                                    {/* Submit Button */}
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white font-medium py-2.5 transition-all duration-200 shadow-lg hover:shadow-red-500/25"
                                    >
                                        {processing ? 'Вход...' : 'Войти в игру'}
                                    </Button>
                                </form>

                                {/* Google Login */}
                                <Button
                                    type="button"
                                    onClick={handleGoogleLogin}
                                    variant="outline"
                                    className="w-full border-gray-600 text-gray-300 hover:bg-gray-700 hover:border-gray-500"
                                >
                                    Войти через Google
                                </Button>

                                {/* Divider */}
                                <div className="relative">
                                    <div className="absolute inset-0 flex items-center">
                                        <div className="w-full border-t border-gray-700"></div>
                                    </div>
                                    <div className="relative flex justify-center text-sm">
                                        <span className="px-2 bg-black/40 text-gray-400">или</span>
                                    </div>
                                </div>

                                {/* Register Link */}
                                <div className="text-center space-y-3">
                                    <p className="text-gray-400 text-sm">
                                        Нет аккаунта?
                                    </p>
                                    <Button
                                        type="button"
                                        onClick={() => setShowRegisterModal(true)}
                                        variant="outline"
                                        className="w-full border-red-600/50 text-red-400 hover:bg-red-600/10 hover:border-red-500"
                                    >
                                        Создать аккаунт
                                    </Button>
                                </div>

                                {/* Forgot Password */}
                                <div className="text-center">
                                    <Link
                                        href={route('password.request')}
                                        className="text-sm text-gray-400 hover:text-red-400 transition-colors"
                                    >
                                        Забыли пароль?
                                    </Link>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>

            {/* Register Modal */}
            {showRegisterModal && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-6">
                    <Card className="w-full max-w-md bg-black/40 backdrop-blur-sm border-red-800/50 shadow-2xl">
                        <CardHeader className="space-y-4 pb-6">
                            <CardTitle className="text-2xl font-bold text-center text-gray-100">
                                Регистрация
                            </CardTitle>
                            <p className="text-center text-gray-400 text-sm">
                                Создайте аккаунт для игры в Mafia
                            </p>
                        </CardHeader>

                        <CardContent className="space-y-6">
                            <form onSubmit={submitRegister} className="space-y-4">
                                {/* Name Field */}
                                <div className="space-y-2">
                                    <label htmlFor="register_name" className="text-sm font-medium text-gray-300">
                                        Имя пользователя
                                    </label>
                                    <div className="relative">
                                        <User className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                        <Input
                                            id="register_name"
                                            type="text"
                                            value={registerData.name}
                                            onChange={(e) => setRegisterData('name', e.target.value)}
                                            className="pl-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                            placeholder="Введите имя пользователя"
                                            required
                                        />
                                    </div>
                                    {registerErrors.name && (
                                        <p className="text-red-400 text-sm">{registerErrors.name}</p>
                                    )}
                                </div>

                                {/* Email Field */}
                                <div className="space-y-2">
                                    <label htmlFor="register_email" className="text-sm font-medium text-gray-300">
                                        Email
                                    </label>
                                    <div className="relative">
                                        <Mail className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                        <Input
                                            id="register_email"
                                            type="email"
                                            value={registerData.email}
                                            onChange={(e) => setRegisterData('email', e.target.value)}
                                            className="pl-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                            placeholder="your@email.com"
                                            required
                                        />
                                    </div>
                                    {registerErrors.email && (
                                        <p className="text-red-400 text-sm">{registerErrors.email}</p>
                                    )}
                                </div>

                                {/* Password Field */}
                                <div className="space-y-2">
                                    <label htmlFor="register_password" className="text-sm font-medium text-gray-300">
                                        Пароль
                                    </label>
                                    <div className="relative">
                                        <Lock className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                        <Input
                                            id="register_password"
                                            type={showRegisterPassword ? "text" : "password"}
                                            value={registerData.password}
                                            onChange={(e) => setRegisterData('password', e.target.value)}
                                            className="pl-10 pr-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                            placeholder="••••••••"
                                            required
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowRegisterPassword(!showRegisterPassword)}
                                            className="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-500 hover:text-gray-300"
                                        >
                                            {showRegisterPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                        </button>
                                    </div>
                                    {registerErrors.password && (
                                        <p className="text-red-400 text-sm">{registerErrors.password}</p>
                                    )}
                                </div>

                                {/* Password Confirmation Field */}
                                <div className="space-y-2">
                                    <label htmlFor="register_password_confirmation" className="text-sm font-medium text-gray-300">
                                        Подтверждение пароля
                                    </label>
                                    <div className="relative">
                                        <Lock className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-500" />
                                        <Input
                                            id="register_password_confirmation"
                                            type={showRegisterPasswordConfirm ? "text" : "password"}
                                            value={registerData.password_confirmation}
                                            onChange={(e) => setRegisterData('password_confirmation', e.target.value)}
                                            className="pl-10 pr-10 bg-gray-900/50 border-gray-700 text-white placeholder-gray-500 focus:border-red-500 focus:ring-red-500"
                                            placeholder="••••••••"
                                            required
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowRegisterPasswordConfirm(!showRegisterPasswordConfirm)}
                                            className="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-500 hover:text-gray-300"
                                        >
                                            {showRegisterPasswordConfirm ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                        </button>
                                    </div>
                                    {registerErrors.password_confirmation && (
                                        <p className="text-red-400 text-sm">{registerErrors.password_confirmation}</p>
                                    )}
                                </div>

                                {/* Submit Button */}
                                <Button
                                    type="submit"
                                    disabled={registerProcessing}
                                    className="w-full bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white font-medium py-2.5 transition-all duration-200 shadow-lg hover:shadow-red-500/25"
                                >
                                    {registerProcessing ? 'Регистрация...' : 'Создать аккаунт'}
                                </Button>
                            </form>

                            {/* Divider */}
                            <div className="relative">
                                <div className="absolute inset-0 flex items-center">
                                    <div className="w-full border-t border-gray-700"></div>
                                </div>
                                <div className="relative flex justify-center text-sm">
                                    <span className="px-2 bg-black/40 text-gray-400">или</span>
                                </div>
                            </div>

                            {/* Google Registration */}
                            <Button
                                type="button"
                                onClick={handleGoogleLogin}
                                variant="outline"
                                className="w-full border-gray-600 text-gray-300 hover:bg-gray-700 hover:border-gray-500"
                            >
                                Войти через Google
                            </Button>

                            {/* Close Button */}
                            <div className="text-center">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => setShowRegisterModal(false)}
                                    className="text-gray-400 hover:text-gray-300"
                                >
                                    Отмена
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            )}
        </>
    );
}
