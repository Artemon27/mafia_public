import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { Badge } from '@/components/ui/badge';
import { Separator } from '@/components/ui/separator';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { GameType, GameTypeLabels, GameTypeDescriptions } from '@/types/enums';

interface GameCreateFormProps {
    onClose: () => void;
}

interface GameFormData {
    name: string;
    game_type: GameType;
    max_players: number;
    with_bots: boolean;
    choose_role: boolean;
    // Кастомные настройки ролей
    mafia_count: number;
    maniac_count: number;
    doctor_count: number;
    komissar_enabled: boolean;
    sergeant_enabled: boolean;
    [key: string]: string | number | boolean;
}

export default function GameCreateForm({ onClose }: GameCreateFormProps) {
    const { data, setData, post, processing, errors } = useForm<GameFormData>({
        name: '',
        game_type: GameType.CLASSIC,
        max_players: 8,
        with_bots: false,
        choose_role: false,
        mafia_count: 0,
        maniac_count: 0,
        doctor_count: 0,
        komissar_enabled: false,
        sergeant_enabled: false,
    });

    console.log(errors);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/games');
    };

        const handleGameTypeChange = (value: GameType) => {
        setData('game_type', value);

        // Сбрасываем кастомные настройки при переключении на обычную игру
        if (value === GameType.CLASSIC) {
            setData(prev => ({
                ...prev,
                mafia_count: 0,
                maniac_count: 0,
                doctor_count: 0,
                komissar_enabled: false,
                sergeant_enabled: false,
            }));
        } else {
            // Устанавливаем базовые значения для кастомной игры
            setData(prev => ({
                ...prev,
                mafia_count: Math.floor(prev.max_players / 5),
                maniac_count: 0,
                doctor_count: 0,
                komissar_enabled: false,
                sergeant_enabled: false,
            }));
        }
    };

    const handlePlayersChange = (value: number) => {
        setData('max_players', value);

                // Автоматически корректируем роли при изменении количества игроков
        if (data.game_type === GameType.CUSTOM) {
            const maxMafia = Math.floor(value / 5);
            const maxManiac = Math.floor(value / 8);
            const maxDoctor = Math.floor(value / 8);

            setData(prev => ({
                ...prev,
                max_players: value,
                mafia_count: Math.min(prev.mafia_count, maxMafia),
                maniac_count: Math.min(prev.maniac_count, maxManiac),
                doctor_count: Math.min(prev.doctor_count, maxDoctor),
            }));
        }
    };

    const getMaxMafia = () => Math.floor(data.max_players / 5);
    const getMaxManiac = () => Math.floor(data.max_players / 8);
    const getMaxDoctor = () => Math.floor(data.max_players / 8);

    const validateMinimumEvil = () => {
        return data.mafia_count + data.maniac_count >= 1;
    };

    const getCitizenCount = () => {
        return data.max_players - data.mafia_count - data.maniac_count - data.doctor_count - (data.komissar_enabled ? 1 : 0) - (data.sergeant_enabled ? 1 : 0);
    };

        const getRolesSummary = () => {
        const roles = [];

        if (data.game_type === GameType.CLASSIC) {
            roles.push('Автоматическое распределение ролей');
        } else {
            const citizenCount = getCitizenCount();
            if (citizenCount > 0) roles.push(`Граждане: ${citizenCount}`);
            if (data.mafia_count > 0) roles.push(`Мафиози: ${data.mafia_count}`);
            if (data.maniac_count > 0) roles.push(`Маньяки: ${data.maniac_count}`);
            if (data.doctor_count > 0) roles.push(`Доктора: ${data.doctor_count}`);
            if (data.komissar_enabled) roles.push('Комиссар: 1');
            if (data.sergeant_enabled) roles.push('Сержант: 1');
        }

        return roles;
    };

    return (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
            <Card className="w-full max-w-2xl bg-gray-900 border-red-800 max-h-[90vh] overflow-y-auto">
                <CardHeader>
                    <CardTitle className="text-white text-xl">Создать игру</CardTitle>
                </CardHeader>
                <CardContent>
                    <form onSubmit={handleSubmit} className="space-y-6">
                        {/* Основные настройки */}
                        <div className="space-y-4">
                            <div>
                            {errors && Object.keys(errors).length > 0 && (
                                    <p className="text-red-400 text-sm mt-1">{Object.values(errors).map((error: any) => error).join('<br />')}</p>
                                )}
                                <Label htmlFor="name" className="text-gray-300">
                                    Название игры
                                </Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className="bg-gray-800 border-red-800 text-white"
                                    placeholder="Введите название игры"
                                />
                                {errors.name && (
                                    <p className="text-red-400 text-sm mt-1">{errors.name}</p>
                                )}
                            </div>

                            <div>
                                <Label htmlFor="game_type" className="text-gray-300">
                                    Тип игры
                                </Label>
                                <Select value={data.game_type} onValueChange={handleGameTypeChange}>
                                    <SelectTrigger className="bg-gray-800 border-red-800 text-white">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={GameType.CLASSIC}>{GameTypeLabels[GameType.CLASSIC]}</SelectItem>
                                        <SelectItem value={GameType.CUSTOM}>{GameTypeLabels[GameType.CUSTOM]}</SelectItem>
                                    </SelectContent>
                                </Select>
                                {errors.game_type && (
                                    <p className="text-red-400 text-sm mt-1">{errors.game_type}</p>
                                )}
                            </div>

                            <div>
                                <Label htmlFor="max_players" className="text-gray-300">
                                    Количество игроков
                                </Label>
                                <Input
                                    id="max_players"
                                    type="number"
                                    min="5"
                                    max="16"
                                    value={data.max_players}
                                    onChange={(e) => handlePlayersChange(parseInt(e.target.value))}
                                    className="bg-gray-800 border-red-800 text-white"
                                />
                                {errors.max_players && (
                                    <p className="text-red-400 text-sm mt-1">{errors.max_players}</p>
                                )}
                            </div>

                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="with_bots"
                                    checked={data.with_bots}
                                    onCheckedChange={(checked) => setData('with_bots', checked as boolean)}
                                />
                                <Label htmlFor="with_bots" className="text-gray-300">
                                    С ботами (автозаполнение каждые 30 сек)
                                </Label>
                            </div>

                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="choose_role"
                                    checked={data.choose_role}
                                    onCheckedChange={(checked) => setData('choose_role', checked as boolean)}
                                />
                                <Label htmlFor="choose_role" className="text-gray-300">
                                    Выбор роли картами (игроки тянут карточки с ролями)
                                </Label>
                            </div>
                        </div>

                        {/* Кастомные настройки ролей */}
                        {data.game_type === GameType.CUSTOM && (
                            <>
                                <Separator className="bg-gray-700" />
                                <div className="space-y-4">
                                    <h3 className="text-lg font-semibold text-white">Настройки ролей</h3>

                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <Label htmlFor="mafia_count" className="text-gray-300">
                                                Количество мафиози (макс. {getMaxMafia()})
                                            </Label>
                                            <Input
                                                id="mafia_count"
                                                type="number"
                                                min="0"
                                                max={getMaxMafia()}
                                                value={data.mafia_count}
                                                onChange={(e) => setData('mafia_count', parseInt(e.target.value))}
                                                className="bg-gray-800 border-red-800 text-white"
                                            />
                                            {errors.mafia_count && (
                                                <p className="text-red-400 text-sm mt-1">{errors.mafia_count}</p>
                                            )}
                                        </div>

                                        <div>
                                            <Label htmlFor="maniac_count" className="text-gray-300">
                                                Количество маньяков (макс. {getMaxManiac()})
                                            </Label>
                                            <Input
                                                id="maniac_count"
                                                type="number"
                                                min="0"
                                                max={getMaxManiac()}
                                                value={data.maniac_count}
                                                onChange={(e) => setData('maniac_count', parseInt(e.target.value))}
                                                className="bg-gray-800 border-red-800 text-white"
                                            />
                                            {errors.maniac_count && (
                                                <p className="text-red-400 text-sm mt-1">{errors.maniac_count}</p>
                                            )}
                                        </div>

                                        <div>
                                            <Label htmlFor="doctor_count" className="text-gray-300">
                                                Количество докторов (макс. {getMaxDoctor()})
                                            </Label>
                                            <Input
                                                id="doctor_count"
                                                type="number"
                                                min="0"
                                                max={getMaxDoctor()}
                                                value={data.doctor_count}
                                                onChange={(e) => setData('doctor_count', parseInt(e.target.value))}
                                                className="bg-gray-800 border-red-800 text-white"
                                            />
                                            {errors.doctor_count && (
                                                <p className="text-red-400 text-sm mt-1">{errors.doctor_count}</p>
                                            )}
                                        </div>

                                        <div className="flex items-center space-x-2">
                                            <Checkbox
                                                id="komissar_enabled"
                                                checked={data.komissar_enabled}
                                                onCheckedChange={(checked) => setData('komissar_enabled', checked as boolean)}
                                            />
                                            <Label htmlFor="komissar_enabled" className="text-gray-300">
                                                Включить комиссара
                                            </Label>
                                        </div>
                                        <div className="flex items-center space-x-2">
                                            <Checkbox
                                                id="sergeant_enabled"
                                                checked={data.sergeant_enabled}
                                                onCheckedChange={(checked) => setData('sergeant_enabled', checked as boolean)}
                                            />
                                            <Label htmlFor="sergeant_enabled" className="text-gray-300">
                                                Включить сержанта
                                            </Label>
                                        </div>
                                    </div>

                                    {/* Предупреждения */}
                                    {!validateMinimumEvil() && (
                                        <div className="bg-red-900/20 border border-red-800 rounded-lg p-3">
                                            <p className="text-red-400 text-sm">
                                                ⚠️ В игре должен быть минимум 1 мафиози или маньяк
                                            </p>
                                        </div>
                                    )}

                                    {getCitizenCount() < 0 && (
                                        <div className="bg-red-900/20 border border-red-800 rounded-lg p-3">
                                            <p className="text-red-400 text-sm">
                                                ⚠️ Слишком много специальных ролей для данного количества игроков
                                            </p>
                                        </div>
                                    )}
                                </div>
                            </>
                        )}

                        {/* Сводка ролей */}
                        <div className="bg-gray-800 rounded-lg p-4">
                            <h4 className="text-white font-medium mb-2">Сводка ролей:</h4>
                            <div className="flex flex-wrap gap-2">
                                {getRolesSummary().map((role, index) => (
                                    <Badge key={index} variant="outline" className="text-gray-300 border-gray-600">
                                        {role}
                                    </Badge>
                                ))}
                            </div>
                        </div>

                        {/* Кнопки */}
                        <div className="flex gap-3 pt-4">
                            <Button
                                type="submit"
                                disabled={processing || (data.game_type === GameType.CUSTOM && (!validateMinimumEvil() || getCitizenCount() < 0))}
                                className="flex-1 bg-red-700 hover:bg-red-800"
                            >
                                {processing ? 'Создание...' : 'Создать игру'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                                className="flex-1 border-red-700 text-red-400 hover:bg-red-900"
                            >
                                Отмена
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}
