import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Modal,
  Platform,
  Pressable,
  RefreshControl,
  Text as NativeText,
  TextInput,
  View,
  ScrollView,
  type StyleProp,
  type TextInputProps,
  type TextProps,
  type TextStyle,
  type ViewStyle,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { assetUrl } from './api';
import { Icon } from './icon';
import type { IconName } from './icon-paths';
import { brand, fonts, useTheme } from './theme';

type Weight = keyof typeof fonts;

export function Text({ size = 14, weight = 'regular', soft, color, center, style, ...props }: TextProps & { size?: number; weight?: Weight; soft?: boolean; color?: string; center?: boolean }) {
  const theme = useTheme();
  const base: TextStyle = { fontFamily: fonts[weight], fontSize: size, lineHeight: Math.round(size * 1.42), color: color ?? (soft ? theme.textSoft : theme.text), textAlign: center ? 'center' : undefined };
  return <NativeText maxFontSizeMultiplier={1.5} {...props} style={[base, style]} />;
}

export const Title = (props: { children: ReactNode; style?: StyleProp<TextStyle> }) => <Text size={18} weight="bold" accessibilityRole="header" {...props} />;

export function Photo({ url, size, height, radius = 14, style }: { url: string | null | undefined; size?: number; height?: number; radius?: number; style?: StyleProp<ViewStyle> }) {
  const theme = useTheme();
  const source = assetUrl(url);
  return (
    <View style={[{ width: size ?? '100%', height: height ?? size, borderRadius: radius, overflow: 'hidden', backgroundColor: theme.muted, alignItems: 'center', justifyContent: 'center' }, style]}>
      {source ? <Image source={{ uri: source }} style={{ width: '100%', height: '100%' }} contentFit="cover" transition={150} /> : <Icon name="cutlery" size={24} color={theme.textSoft} />}
    </View>
  );
}

export function Button({ label, onPress, kind = 'primary', icon, busy, disabled, style }: { label: string; onPress: () => void; kind?: 'primary' | 'quiet' | 'outline' | 'danger'; icon?: IconName; busy?: boolean; disabled?: boolean; style?: StyleProp<ViewStyle> }) {
  const theme = useTheme();
  const off = disabled || busy;
  const color = kind === 'primary' ? brand.graphite : kind === 'danger' ? theme.danger : theme.text;
  const background = kind === 'primary' ? brand.yellow : kind === 'quiet' ? theme.muted : 'transparent';
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: !!off, busy: !!busy }}
      disabled={off}
      onPress={onPress}
      style={({ pressed }) => [
        { minHeight: 52, borderRadius: 14, paddingHorizontal: 18, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center', backgroundColor: background, opacity: disabled ? 0.45 : pressed ? 0.75 : 1 },
        (kind === 'outline' || kind === 'danger') && { borderWidth: 1, borderColor: kind === 'danger' ? theme.danger : theme.border },
        style,
      ]}>
      {busy ? (
        <ActivityIndicator color={color} />
      ) : (
        <>
          {icon ? <Icon name={icon} size={20} color={color} /> : null}
          <Text size={15} weight="semibold" color={color} numberOfLines={1}>
            {label}
          </Text>
        </>
      )}
    </Pressable>
  );
}

export function IconButton({ name, label, onPress, color, background, size = 44, fill, badge }: { name: IconName; label: string; onPress: () => void; color?: string; background?: string; size?: number; fill?: boolean; badge?: number }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={badge ? `${label}, ${badge}` : label} hitSlop={size < 44 ? (44 - size) / 2 : 0} onPress={onPress} style={({ pressed }) => ({ width: size, height: size, borderRadius: size / 2, alignItems: 'center', justifyContent: 'center', backgroundColor: background, opacity: pressed ? 0.6 : 1 })}>
      <Icon name={name} size={Math.min(24, size * 0.56)} color={color} fill={fill} />
      {badge ? (
        <View style={{ position: 'absolute', top: 2, right: 0, minWidth: 18, height: 18, borderRadius: 9, paddingHorizontal: 4, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' }}>
          <Text size={11} weight="bold" color={brand.graphite} style={{ lineHeight: 15 }} maxFontSizeMultiplier={1}>
            {badge}
          </Text>
        </View>
      ) : null}
    </Pressable>
  );
}

/**
 * No iPhone, reescrever o campo a cada letra perde a tecla que chega no meio do caminho. Aqui o texto só volta
 * para o campo quando muda por fora ou por máscara; enquanto a pessoa digita, quem manda é o próprio campo.
 */
function useFieldText({ value, onChangeText, onEndEditing }: TextInputProps): Pick<TextInputProps, 'value' | 'defaultValue' | 'onChangeText' | 'onEndEditing'> {
  const [typed, setTyped] = useState(value);
  const [written, setWritten] = useState({ text: value, pending: false });
  if (value !== typed) {
    setTyped(value);
    setWritten({ text: value, pending: true });
  }
  if (Platform.OS === 'web' || value === undefined) return { value, onChangeText, onEndEditing };
  const change = (text: string) => {
    setTyped(text);
    setWritten((w) => (w.pending ? { ...w, pending: false } : w));
    onChangeText?.(text);
  };
  return {
    defaultValue: written.text,
    value: written.pending ? written.text : undefined,
    onChangeText: change,
    // Se alguma tecla não foi avisada, ao sair do campo vale o que está na tela.
    onEndEditing: (e) => {
      if (e.nativeEvent.text !== typed) change(e.nativeEvent.text);
      onEndEditing?.(e);
    },
  };
}

export function Field({ label, hint, style, ...props }: TextInputProps & { label: string; hint?: string; style?: StyleProp<ViewStyle> }) {
  const theme = useTheme();
  const [focused, setFocused] = useState(false);
  const text = useFieldText(props);
  return (
    <View style={[{ gap: 6 }, style]}>
      <Text size={13} weight="medium">
        {label}
      </Text>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={theme.textSoft}
        selectionColor={brand.yellow}
        maxFontSizeMultiplier={1.4}
        {...props}
        {...text}
        onFocus={(e) => (setFocused(true), props.onFocus?.(e))}
        onBlur={(e) => (setFocused(false), props.onBlur?.(e))}
        style={{ minHeight: props.multiline ? 88 : 50, borderRadius: 12, borderWidth: 1.5, borderColor: focused ? brand.yellow : theme.border, backgroundColor: theme.surface, color: theme.text, fontFamily: fonts.regular, fontSize: 15, paddingHorizontal: 14, paddingVertical: 12, textAlignVertical: props.multiline ? 'top' : 'center' }}
      />
      {hint ? (
        <Text size={12} soft>
          {hint}
        </Text>
      ) : null}
    </View>
  );
}

export function Chip({ label, selected, onPress }: { label: string; selected?: boolean; onPress: () => void }) {
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ selected: !!selected }} onPress={onPress} style={{ minHeight: 44, borderRadius: 12, paddingHorizontal: 16, justifyContent: 'center', backgroundColor: selected ? brand.yellow : theme.muted }}>
      <Text size={13} weight={selected ? 'semibold' : 'medium'} color={selected ? brand.graphite : theme.text}>
        {label}
      </Text>
    </Pressable>
  );
}

/** Opção única em linha: endereço, pagamento, veículo. */
export function Choice({ label, detail, icon, selected, onPress }: { label: string; detail?: string; icon?: IconName; selected: boolean; onPress: () => void }) {
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="radio" accessibilityState={{ checked: selected }} onPress={onPress} style={{ minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 14, borderWidth: 1.5, borderColor: selected ? brand.yellow : theme.border, backgroundColor: theme.surface, paddingHorizontal: 14, paddingVertical: 10 }}>
      {icon ? <Icon name={icon} size={21} /> : null}
      <View style={{ flex: 1 }}>
        <Text size={14} weight="medium">
          {label}
        </Text>
        {detail ? (
          <Text size={12.5} soft>
            {detail}
          </Text>
        ) : null}
      </View>
      <View style={{ width: 22, height: 22, borderRadius: 11, borderWidth: selected ? 7 : 2, borderColor: selected ? brand.yellow : theme.textSoft, backgroundColor: selected ? brand.graphite : 'transparent' }} />
    </Pressable>
  );
}

export function Check({ label, detail, checked, disabled = false, onChange }: { label: string; detail?: string; checked: boolean; disabled?: boolean; onChange: (value: boolean) => void }) {
  const theme = useTheme();
  return (
    <Pressable accessibilityRole="checkbox" accessibilityState={{ checked, disabled }} disabled={disabled} onPress={() => onChange(!checked)} style={{ opacity: disabled ? 0.45 : 1, minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
      <View style={{ width: 24, height: 24, borderRadius: 7, borderWidth: checked ? 0 : 2, borderColor: theme.textSoft, backgroundColor: checked ? brand.yellow : 'transparent', alignItems: 'center', justifyContent: 'center' }}>{checked ? <Icon name="check" size={17} color={brand.graphite} /> : null}</View>
      <View style={{ flex: 1 }}>
        <Text size={13.5} weight={detail ? 'semibold' : 'regular'}>
          {label}
        </Text>
        {detail ? (
          <Text size={12.5} soft>
            {detail}
          </Text>
        ) : null}
      </View>
    </Pressable>
  );
}

export function Notice({ title, text, kind = 'info' }: { title?: string; text: string | null | undefined; kind?: 'info' | 'error' }) {
  const theme = useTheme();
  if (!text) return null;
  return (
    <View accessibilityLiveRegion="polite" accessibilityRole="alert" style={{ flexDirection: 'row', gap: 10, alignItems: 'center', borderRadius: 12, backgroundColor: theme.muted, borderLeftWidth: 4, borderLeftColor: kind === 'error' ? theme.danger : brand.yellow, paddingHorizontal: 14, paddingVertical: 12 }}>
      <View style={{ flex: 1 }}>
        {title ? (
          <Text size={14} weight="semibold">
            {title}
          </Text>
        ) : null}
        <Text size={13.5} weight={title ? 'regular' : 'medium'} soft={!!title}>
          {text}
        </Text>
      </View>
    </View>
  );
}

export function Empty({ icon, title, text, action, onAction }: { icon: IconName; title: string; text?: string; action?: string; onAction?: () => void }) {
  const theme = useTheme();
  return (
    <View style={{ alignItems: 'center', gap: 8, paddingVertical: 48, paddingHorizontal: 24 }}>
      <View style={{ width: 68, height: 68, borderRadius: 34, backgroundColor: theme.muted, alignItems: 'center', justifyContent: 'center', marginBottom: 6 }}>
        <Icon name={icon} size={30} color={theme.dark ? brand.yellow : theme.text} />
      </View>
      <Text size={16} weight="semibold" center>
        {title}
      </Text>
      {text ? (
        <Text size={14} soft center>
          {text}
        </Text>
      ) : null}
      {action && onAction ? <Button label={action} onPress={onAction} style={{ marginTop: 10 }} /> : null}
    </View>
  );
}

/** Espera, erro ou conteúdo de uma leitura da API. */
export function Loaded<T>({ load, children }: { load: { data: T | null; error: string | null; reload: () => void }; children: (data: T) => ReactNode }) {
  if (load.data !== null) return <>{children(load.data)}</>;
  if (load.error) return <Empty icon="refresh" title="Não deu para carregar" text={load.error} action="Tentar de novo" onAction={load.reload} />;
  return (
    <View style={{ paddingVertical: 64 }}>
      <ActivityIndicator size="large" color={brand.yellow} accessibilityLabel="Carregando" />
    </View>
  );
}

export function Header({ title, right, onBack }: { title: string; right?: ReactNode; onBack?: () => void }) {
  const router = useRouter();
  const back = onBack ?? (() => (router.canGoBack() ? router.back() : router.replace('/')));
  return (
    <View style={{ height: 54, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 8 }}>
      <IconButton name="left" label="Voltar" onPress={back} />
      <Text size={16} weight="semibold" center numberOfLines={1} accessibilityRole="header" style={{ flex: 1 }}>
        {title}
      </Text>
      <View style={{ width: 44, alignItems: 'center' }}>{right}</View>
    </View>
  );
}

/** Tela com rolagem, área segura, teclado e um rodapé fixo opcional. */
export function Screen({ header, footer, children, onRefresh, refreshing, padded = true, bottomInset = true }: { header?: ReactNode; footer?: ReactNode; children: ReactNode; onRefresh?: () => void; refreshing?: boolean; padded?: boolean; bottomInset?: boolean }) {
  const theme = useTheme();
  const insets = useSafeAreaInsets();
  const bottom = bottomInset ? insets.bottom : 0;
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, backgroundColor: theme.background, paddingTop: insets.top }}>
      {header}
      <ScrollView
        style={{ flex: 1 }}
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ gap: 16, paddingHorizontal: padded ? 18 : 0, paddingTop: 8, paddingBottom: 24 + (footer ? 0 : bottom), width: '100%', maxWidth: 640, alignSelf: 'center' }}
        refreshControl={onRefresh ? <RefreshControl refreshing={!!refreshing} onRefresh={onRefresh} tintColor={brand.yellow} colors={[brand.graphite]} /> : undefined}>
        {children}
      </ScrollView>
      {footer ? <View style={{ paddingHorizontal: 18, paddingTop: 12, paddingBottom: 12 + bottom, gap: 10, borderTopWidth: 1, borderTopColor: theme.border, backgroundColor: theme.background }}>{footer}</View> : null}
    </KeyboardAvoidingView>
  );
}

/** Painel que sobe de baixo. */
export function Sheet({ open, onClose, children }: { open: boolean; onClose: () => void; children: ReactNode }) {
  const theme = useTheme();
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={open} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,.5)' }}>
        <Pressable accessibilityLabel="Fechar" accessibilityRole="button" onPress={onClose} style={{ flex: 1, minHeight: 60 }} />
        <View style={{ maxHeight: '88%', width: '100%', maxWidth: 640, alignSelf: 'center', borderTopLeftRadius: 24, borderTopRightRadius: 24, overflow: 'hidden', backgroundColor: theme.dark ? theme.surface : theme.background, paddingBottom: insets.bottom }}>{children}</View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

type Question = { title: string; text?: string; confirm: string; /** Nulo quando só há o que ler. */ cancel?: string | null; danger?: boolean };
const ConfirmContext = createContext<(question: Question) => Promise<boolean>>(async () => false);
export const useConfirm = () => useContext(ConfirmContext);

export function ConfirmProvider({ children }: { children: ReactNode }) {
  const [question, setQuestion] = useState<Question | null>(null);
  const answer = useRef<(value: boolean) => void>(() => {});
  const ask = useCallback((next: Question) => {
    answer.current(false);
    setQuestion(next);
    return new Promise<boolean>((resolve) => {
      answer.current = resolve;
    });
  }, []);
  const close = (value: boolean) => {
    setQuestion(null);
    answer.current(value);
  };
  return (
    <ConfirmContext.Provider value={ask}>
      {children}
      <Sheet open={question !== null} onClose={() => close(false)}>
        {question ? (
          <View style={{ padding: 22, gap: 12 }}>
            <Title>{question.title}</Title>
            {question.text ? <Text soft>{question.text}</Text> : null}
            <Button label={question.confirm} kind={question.danger ? 'danger' : 'primary'} onPress={() => close(true)} style={{ marginTop: 6 }} />
            {question.cancel === null ? null : <Button label={question.cancel ?? 'Voltar'} kind="quiet" onPress={() => close(false)} />}
          </View>
        ) : null}
      </Sheet>
    </ConfirmContext.Provider>
  );
}

export function Row({ icon, label, value, onPress, danger }: { icon?: IconName; label: string; value?: string; onPress?: () => void; danger?: boolean }) {
  const theme = useTheme();
  const color = danger ? theme.danger : theme.text;
  return (
    <Pressable disabled={!onPress} accessibilityRole={onPress ? 'button' : undefined} onPress={onPress} style={({ pressed }) => ({ minHeight: 54, flexDirection: 'row', alignItems: 'center', gap: 14, borderBottomWidth: 1, borderBottomColor: theme.border, opacity: pressed ? 0.6 : 1 })}>
      {icon ? <Icon name={icon} size={21} color={color} /> : null}
      <Text size={14.5} color={color} soft={!!value && !danger} style={{ flex: value ? undefined : 1 }}>
        {label}
      </Text>
      {value ? (
        <Text size={14.5} weight="medium" numberOfLines={2} style={{ flex: 1, textAlign: 'right' }}>
          {value}
        </Text>
      ) : null}
      {onPress ? <Icon name="right" size={18} color={theme.textSoft} /> : null}
    </Pressable>
  );
}
