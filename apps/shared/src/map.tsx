import { getCurrentPositionAsync, requestForegroundPermissionsAsync } from 'expo-location';
import { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import MapView, { Marker, Polyline, type Region } from 'react-native-maps';

import { regionFor, type Point } from './geo';
import { Icon } from './icon';
import type { IconName } from './icon-paths';
import { brand } from './theme';
import { Button, IconButton, Notice } from './ui';

export type Pin = { id: string; point: Point; icon: IconName; label: string; dark?: boolean };
export type GuideProps = { line: Point[]; to: Point | null; icon: IconName; label: string; me: Point | null; bearing: number | null; showMe: boolean };
export const hasMaps = true;

const near = ({ lat, lng }: Point, delta = 0.008): Region => ({ latitude: lat, longitude: lng, latitudeDelta: delta, longitudeDelta: delta });
const place = ({ lat, lng }: Point) => ({ latitude: lat, longitude: lng });

/** Mapa que acompanha os pontos; `also` entra no enquadramento sem ganhar pino. Se a pessoa arrasta, ele para de se mexer sozinho até ela tocar em centralizar. */
export function LiveMap({ pins, also, me = false, height = 280 }: { pins: Pin[]; also?: Point | null; me?: boolean; height?: number }) {
  const map = useRef<MapView>(null);
  const [free, setFree] = useState(false);
  const [ready, setReady] = useState(false);
  const points = [...pins.map((p) => p.point), ...(also ? [also] : [])];
  const where = points.map((p) => `${p.lat},${p.lng}`).join(';');
  useEffect(() => {
    if (!ready || free || !pins.length) return;
    map.current?.animateToRegion(regionFor(points));
    // Só quando algum ponto muda de lugar: a lista é refeita a cada leitura.
  }, [where, free, ready]);
  if (!pins.length) return null;
  return (
    <View style={[styles.frame, { height }]}>
      <MapView ref={map} style={StyleSheet.absoluteFill} initialRegion={regionFor(points)} onMapReady={() => setReady(true)} onPanDrag={() => free || setFree(true)} showsUserLocation={me} showsPointsOfInterests={false} toolbarEnabled={false} rotateEnabled={false} pitchEnabled={false}>
        {pins.map((p) => (
          <Marker key={p.id} coordinate={place(p.point)} anchor={{ x: 0.5, y: 0.5 }} title={p.label} accessibilityLabel={p.label}>
            <View style={[styles.pin, p.dark ? { backgroundColor: brand.graphite } : null]}><Icon name={p.icon} size={20} color={p.dark ? brand.yellow : brand.graphite} /></View>
          </Marker>
        ))}
      </MapView>
      {free ? <View style={styles.corner}><IconButton name="target" label="Centralizar o mapa" background={brand.white} color={brand.graphite} onPress={() => setFree(false)} /></View> : null}
    </View>
  );
}

/** Mapa que anda com o entregador, virado para onde ele vai, com o caminho desenhado. Ocupa o espaço que sobrar na tela. */
export function GuideMap({ line, to, icon, label, me, bearing, showMe }: GuideProps) {
  const map = useRef<MapView>(null);
  const [free, setFree] = useState(false);
  const [ready, setReady] = useState(false);
  const start = me ?? to;
  useEffect(() => {
    if (!ready || free || !me) return;
    // O Google usa zoom e a Apple usa altitude.
    map.current?.animateCamera({ center: place(me), ...(bearing === null ? {} : { heading: bearing }), pitch: 0, zoom: 17, altitude: 700 }, { duration: 900 });
  }, [me?.lat, me?.lng, bearing, free, ready]);
  if (!start) return <View style={{ flex: 1 }} />;
  return (
    <View style={{ flex: 1 }}>
      <MapView ref={map} style={StyleSheet.absoluteFill} initialRegion={near(start)} onMapReady={() => setReady(true)} onPanDrag={() => free || setFree(true)} showsUserLocation={showMe} showsMyLocationButton={false} showsCompass={false} showsPointsOfInterests={false} toolbarEnabled={false} pitchEnabled={false}>
        {line.length > 1 ? <Polyline coordinates={line.map(place)} strokeColor={brand.graphite} strokeWidth={10} zIndex={1} /> : null}
        {line.length > 1 ? <Polyline coordinates={line.map(place)} strokeColor={brand.yellow} strokeWidth={6} zIndex={2} /> : null}
        {to ? (
          <Marker coordinate={place(to)} anchor={{ x: 0.5, y: 0.5 }} title={label} accessibilityLabel={label}>
            <View style={styles.pin}><Icon name={icon} size={20} color={brand.graphite} /></View>
          </Marker>
        ) : null}
      </MapView>
      {free ? <View style={styles.corner}><IconButton name="target" label="Voltar para a minha posição" background={brand.white} color={brand.graphite} onPress={() => setFree(false)} /></View> : null}
    </View>
  );
}

/** Mapa com o pino parado no centro: a pessoa move o mapa até a porta de casa. */
export function PointPicker({ start, found, onChange }: { start: Point | null; found: boolean; onChange: (point: Point) => void }) {
  const map = useRef<MapView>(null);
  const moved = useRef(found);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const here = async () => {
    setBusy(true);
    setError(null);
    try {
      if (!(await requestForegroundPermissionsAsync()).granted) throw new Error('denied');
      const { coords } = await getCurrentPositionAsync({});
      const point = { lat: coords.latitude, lng: coords.longitude };
      moved.current = true;
      onChange(point);
      map.current?.animateToRegion(near(point, 0.004));
    } catch {
      setError('Não consegui ver onde você está. Mova o mapa com o dedo.');
    } finally {
      setBusy(false);
    }
  };
  return (
    <View style={{ gap: 12 }}>
      <View style={[styles.frame, { height: 380 }]}>
        <MapView
          ref={map}
          style={StyleSheet.absoluteFill}
          // Sem nenhuma referência, começa mostrando o Brasil.
          initialRegion={start ? near(start, found ? 0.004 : 0.05) : { latitude: -15.8, longitude: -47.9, latitudeDelta: 35, longitudeDelta: 35 }}
          onPanDrag={() => (moved.current = true)}
          onRegionChangeComplete={(r) => moved.current && onChange({ lat: r.latitude, lng: r.longitude })}
          toolbarEnabled={false}
          rotateEnabled={false}
          pitchEnabled={false}
        />
        <View pointerEvents="none" style={[StyleSheet.absoluteFill, styles.middle]}>
          <View style={styles.pin}><Icon name="home" size={20} color={brand.graphite} /></View>
          <View style={styles.stem} />
          {/* Metade de baixo vazia: a ponta da haste fica no centro exato do mapa. */}
          <View style={{ height: 58 }} />
        </View>
      </View>
      <Notice kind="error" text={error} />
      <Button label="Usar a minha localização" icon="target" kind="quiet" busy={busy} onPress={here} />
    </View>
  );
}

const styles = StyleSheet.create({
  frame: { borderRadius: 18, overflow: 'hidden' },
  corner: { position: 'absolute', right: 10, top: 10 },
  middle: { alignItems: 'center', justifyContent: 'center' },
  pin: { width: 42, height: 42, borderRadius: 21, borderWidth: 2, borderColor: brand.white, backgroundColor: brand.yellow, alignItems: 'center', justifyContent: 'center' },
  stem: { width: 3, height: 16, backgroundColor: brand.graphite },
});
