//! Reglas de la pizarra de UNA clase. No sabe nada de red ni de archivos,
//! por eso es fácil de probar. El tiempo se pasa como parámetro (milisegundos).
use serde::{Deserialize, Serialize};
use std::collections::HashSet;

pub const LEASE_MS: u64 = 30_000; // cuánto dura el lápiz si no haces nada
pub const MAX_POINTS: usize = 5_000;
pub const MAX_STROKES: usize = 20_000;

#[derive(Debug, Clone, PartialEq, Serialize, Deserialize)]
pub struct Person {
    pub id: String,
    pub name: String,
    pub teacher: bool,
}

/// Lo que manda el navegador al terminar un trazo.
#[derive(Debug, Clone, Deserialize)]
pub struct StrokeIn {
    pub color: String,
    pub width: f32,
    pub points: Vec<[f32; 2]>,
}

/// Trazo ya aceptado (puntos entre 0 y 1, para que se vea igual en cualquier pantalla).
#[derive(Debug, Clone, PartialEq, Serialize, Deserialize)]
pub struct Stroke {
    pub id: u64,
    pub by: String,
    pub color: String,
    pub width: f32,
    pub points: Vec<[f32; 2]>,
}

#[derive(Debug, Clone, PartialEq, Serialize)]
#[serde(tag = "type", rename_all = "snake_case")]
pub enum Out {
    Stroke {
        stroke: Stroke,
    },
    Pencil {
        holder: Option<Person>,
        queue: Vec<Person>,
    },
    Cleared,
}

#[derive(Debug, PartialEq)]
pub enum RoomError {
    NoPencil,
    OnlyTeacher,
    Invalid(&'static str),
    Full,
}

impl RoomError {
    pub fn code(&self) -> &'static str {
        match self {
            RoomError::NoPencil => "no_pencil",
            RoomError::OnlyTeacher => "only_teacher",
            RoomError::Invalid(_) => "invalid",
            RoomError::Full => "board_full",
        }
    }
    pub fn message(&self) -> String {
        match self {
            RoomError::NoPencil => "No tienes el lápiz. Pídelo primero.".into(),
            RoomError::OnlyTeacher => "Solo el profesor puede hacer eso.".into(),
            RoomError::Invalid(m) => (*m).into(),
            RoomError::Full => "La pizarra está llena, pide al profesor que la limpie.".into(),
        }
    }
}

#[derive(Default)]
pub struct Room {
    pub strokes: Vec<Stroke>,
    pub version: u64,
    holder: Option<Person>,
    deadline: u64,
    queue: Vec<Person>,
    seen: HashSet<String>,
}

impl Room {
    pub fn new() -> Self {
        Self::default()
    }

    /// Reconstruye la pizarra con lo que se guardó en disco.
    pub fn restore(strokes: Vec<Stroke>, seen: HashSet<String>) -> Self {
        let version = strokes.iter().map(|s| s.id).max().unwrap_or(0);
        Room {
            strokes,
            version,
            seen,
            ..Default::default()
        }
    }

    pub fn pencil_state(&self) -> Out {
        Out::Pencil {
            holder: self.holder.clone(),
            queue: self.queue.clone(),
        }
    }

    /// Si el dueño del lápiz se quedó dormido, se lo pasa al siguiente.
    pub fn tick(&mut self, now: u64) -> Vec<Out> {
        if self.holder.is_some() && now >= self.deadline {
            self.advance(now);
            return vec![self.pencil_state()];
        }
        vec![]
    }

    fn advance(&mut self, now: u64) {
        if self.queue.is_empty() {
            self.holder = None;
        } else {
            self.holder = Some(self.queue.remove(0));
            self.deadline = now + LEASE_MS;
        }
    }

    pub fn pencil_request(&mut self, p: &Person, now: u64) -> Vec<Out> {
        let mut out = self.tick(now);
        match &self.holder {
            None => {
                self.holder = Some(p.clone());
                self.deadline = now + LEASE_MS;
            }
            Some(h) if h.id == p.id => self.deadline = now + LEASE_MS,
            Some(_) => {
                if !self.queue.iter().any(|q| q.id == p.id) {
                    self.queue.push(p.clone());
                }
            }
        }
        out.push(self.pencil_state());
        out
    }

    pub fn pencil_renew(&mut self, p: &Person, now: u64) {
        if self.holder.as_ref().is_some_and(|h| h.id == p.id) {
            self.deadline = now + LEASE_MS;
        }
    }

    /// Soltar el lápiz o salirse de la cola.
    pub fn pencil_release(&mut self, p: &Person, now: u64) -> Vec<Out> {
        if self.holder.as_ref().is_some_and(|h| h.id == p.id) {
            self.advance(now);
        } else {
            self.queue.retain(|q| q.id != p.id);
        }
        vec![self.pencil_state()]
    }

    /// El profesor le quita el lápiz a quien lo tenga.
    pub fn pencil_revoke(&mut self, p: &Person, now: u64) -> Result<Vec<Out>, RoomError> {
        if !p.teacher {
            return Err(RoomError::OnlyTeacher);
        }
        self.advance(now);
        Ok(vec![self.pencil_state()])
    }

    pub fn commit(
        &mut self,
        p: &Person,
        client_op_id: &str,
        s: StrokeIn,
        now: u64,
    ) -> Result<(Vec<Out>, Option<Stroke>), RoomError> {
        let mut out = self.tick(now);
        let has_pencil = p.teacher || self.holder.as_ref().is_some_and(|h| h.id == p.id);
        if !has_pencil {
            return Err(RoomError::NoPencil);
        }
        if client_op_id.is_empty() || client_op_id.len() > 64 {
            return Err(RoomError::Invalid("client_op_id inválido"));
        }
        if self.seen.contains(client_op_id) {
            // Mismo trazo reenviado (por reconexión): lo ignoramos sin error.
            return Ok((out, None));
        }
        validate(&s)?;
        if self.strokes.len() >= MAX_STROKES {
            return Err(RoomError::Full);
        }
        self.pencil_renew(p, now);
        self.version += 1;
        self.seen.insert(client_op_id.to_string());
        let stroke = Stroke {
            id: self.version,
            by: p.id.clone(),
            color: s.color,
            width: s.width,
            points: s.points,
        };
        self.strokes.push(stroke.clone());
        out.push(Out::Stroke {
            stroke: stroke.clone(),
        });
        Ok((out, Some(stroke)))
    }

    pub fn clear(&mut self, p: &Person) -> Result<Vec<Out>, RoomError> {
        if !p.teacher {
            return Err(RoomError::OnlyTeacher);
        }
        self.strokes.clear();
        Ok(vec![Out::Cleared])
    }
}

fn validate(s: &StrokeIn) -> Result<(), RoomError> {
    let c = s.color.as_bytes();
    let color_ok = c.len() == 7 && c[0] == b'#' && c[1..].iter().all(|b| b.is_ascii_hexdigit());
    if !color_ok {
        return Err(RoomError::Invalid("color debe ser #rrggbb"));
    }
    if !(s.width.is_finite() && s.width >= 1.0 && s.width <= 64.0) {
        return Err(RoomError::Invalid("grosor entre 1 y 64"));
    }
    if s.points.is_empty() || s.points.len() > MAX_POINTS {
        return Err(RoomError::Invalid("cantidad de puntos inválida"));
    }
    let bad = s.points.iter().any(|p| {
        !(p[0].is_finite()
            && p[1].is_finite()
            && (0.0..=1.0).contains(&p[0])
            && (0.0..=1.0).contains(&p[1]))
    });
    if bad {
        return Err(RoomError::Invalid("los puntos deben estar entre 0 y 1"));
    }
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;

    fn person(id: &str, teacher: bool) -> Person {
        Person {
            id: id.into(),
            name: id.into(),
            teacher,
        }
    }
    fn stroke() -> StrokeIn {
        StrokeIn {
            color: "#112233".into(),
            width: 4.0,
            points: vec![[0.1, 0.2], [0.3, 0.4]],
        }
    }

    #[test]
    fn sin_lapiz_no_se_dibuja() {
        let mut r = Room::new();
        let ana = person("ana", false);
        assert_eq!(
            r.commit(&ana, "a1", stroke(), 0).unwrap_err(),
            RoomError::NoPencil
        );
    }

    #[test]
    fn con_lapiz_se_dibuja_y_version_sube() {
        let mut r = Room::new();
        let ana = person("ana", false);
        r.pencil_request(&ana, 0);
        let (_, s) = r.commit(&ana, "a1", stroke(), 10).unwrap();
        assert_eq!(s.unwrap().id, 1);
        assert_eq!(r.version, 1);
    }

    #[test]
    fn trazo_repetido_no_se_duplica() {
        let mut r = Room::new();
        let ana = person("ana", false);
        r.pencil_request(&ana, 0);
        r.commit(&ana, "a1", stroke(), 10).unwrap();
        let (_, again) = r.commit(&ana, "a1", stroke(), 20).unwrap();
        assert!(again.is_none());
        assert_eq!(r.strokes.len(), 1);
    }

    #[test]
    fn el_lapiz_pasa_en_orden_de_llegada() {
        let mut r = Room::new();
        let (ana, beto, caro) = (
            person("ana", false),
            person("beto", false),
            person("caro", false),
        );
        r.pencil_request(&ana, 0);
        r.pencil_request(&beto, 1);
        r.pencil_request(&caro, 2);
        r.pencil_release(&ana, 3);
        assert_eq!(
            r.commit(&caro, "c", stroke(), 4).unwrap_err(),
            RoomError::NoPencil
        );
        assert!(r.commit(&beto, "b", stroke(), 4).is_ok());
    }

    #[test]
    fn lapiz_vence_si_no_haces_nada() {
        let mut r = Room::new();
        let (ana, beto) = (person("ana", false), person("beto", false));
        r.pencil_request(&ana, 0);
        r.pencil_request(&beto, 1);
        // pasan más de 30 segundos
        assert!(r.commit(&beto, "b", stroke(), LEASE_MS + 5).is_ok());
        assert_eq!(
            r.commit(&ana, "a", stroke(), LEASE_MS + 6).unwrap_err(),
            RoomError::NoPencil
        );
    }

    #[test]
    fn el_profesor_dibuja_sin_pedir_lapiz_y_puede_quitarlo() {
        let mut r = Room::new();
        let (ana, profe) = (person("ana", false), person("profe", true));
        r.pencil_request(&ana, 0);
        assert!(r.commit(&profe, "p", stroke(), 1).is_ok());
        assert_eq!(
            r.pencil_revoke(&ana, 2).unwrap_err(),
            RoomError::OnlyTeacher
        );
        r.pencil_revoke(&profe, 2).unwrap();
        assert_eq!(
            r.commit(&ana, "a", stroke(), 3).unwrap_err(),
            RoomError::NoPencil
        );
    }

    #[test]
    fn solo_el_profesor_limpia() {
        let mut r = Room::new();
        let (ana, profe) = (person("ana", false), person("profe", true));
        r.pencil_request(&ana, 0);
        r.commit(&ana, "a", stroke(), 1).unwrap();
        assert_eq!(r.clear(&ana).unwrap_err(), RoomError::OnlyTeacher);
        r.clear(&profe).unwrap();
        assert!(r.strokes.is_empty());
    }

    #[test]
    fn rechaza_datos_malos() {
        let mut r = Room::new();
        let profe = person("profe", true);
        let mut s = stroke();
        s.color = "rojo".into();
        assert!(matches!(
            r.commit(&profe, "x", s, 0),
            Err(RoomError::Invalid(_))
        ));
        let mut s = stroke();
        s.points = vec![[2.0, 0.5]];
        assert!(matches!(
            r.commit(&profe, "y", s, 0),
            Err(RoomError::Invalid(_))
        ));
        let mut s = stroke();
        s.width = 500.0;
        assert!(matches!(
            r.commit(&profe, "z", s, 0),
            Err(RoomError::Invalid(_))
        ));
    }
}
