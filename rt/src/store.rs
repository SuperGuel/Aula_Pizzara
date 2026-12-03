//! Guarda los trazos en un archivo de texto por clase (una línea JSON por evento).
//! Así, si reinicias el servicio, la pizarra sigue como estaba.
use crate::room::{Room, Stroke};
use serde::{Deserialize, Serialize};
use std::collections::HashSet;
use std::fs::{self, OpenOptions};
use std::io::Write;
use std::path::PathBuf;

#[derive(Serialize, Deserialize)]
#[serde(tag = "op", rename_all = "snake_case")]
enum Line {
    Stroke {
        client_op_id: String,
        stroke: Stroke,
    },
    Clear,
}

#[derive(Clone)]
pub struct Store {
    dir: PathBuf,
}

impl Store {
    pub fn new(dir: impl Into<PathBuf>) -> Self {
        let dir = dir.into();
        let _ = fs::create_dir_all(&dir);
        Store { dir }
    }

    fn path(&self, lesson: u64) -> PathBuf {
        self.dir.join(format!("clase-{lesson}.jsonl"))
    }

    pub fn load(&self, lesson: u64) -> Room {
        let mut strokes: Vec<Stroke> = vec![];
        let mut seen = HashSet::new();
        if let Ok(text) = fs::read_to_string(self.path(lesson)) {
            for line in text.lines() {
                match serde_json::from_str::<Line>(line) {
                    Ok(Line::Stroke {
                        client_op_id,
                        stroke,
                    }) => {
                        seen.insert(client_op_id);
                        strokes.push(stroke);
                    }
                    Ok(Line::Clear) => strokes.clear(),
                    Err(_) => {} // línea dañada: la saltamos
                }
            }
        }
        Room::restore(strokes, seen)
    }

    pub fn append_stroke(&self, lesson: u64, client_op_id: &str, stroke: &Stroke) {
        self.write(
            lesson,
            &Line::Stroke {
                client_op_id: client_op_id.into(),
                stroke: stroke.clone(),
            },
        );
    }

    pub fn append_clear(&self, lesson: u64) {
        self.write(lesson, &Line::Clear);
    }

    fn write(&self, lesson: u64, line: &Line) {
        if let Ok(mut f) = OpenOptions::new()
            .create(true)
            .append(true)
            .open(self.path(lesson))
        {
            let _ = writeln!(f, "{}", serde_json::to_string(line).unwrap());
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::room::{Person, StrokeIn};

    #[test]
    fn lo_guardado_se_recupera() {
        let dir = std::env::temp_dir().join(format!("pizarra-test-{}", std::process::id()));
        let store = Store::new(&dir);
        let profe = Person {
            id: "p".into(),
            name: "Profe".into(),
            teacher: true,
        };
        let mut room = Room::new();
        let s = StrokeIn {
            color: "#000000".into(),
            width: 3.0,
            points: vec![[0.5, 0.5]],
        };
        let (_, st) = room.commit(&profe, "op1", s, 0).unwrap();
        store.append_stroke(9, "op1", &st.unwrap());

        let again = store.load(9);
        assert_eq!(again.strokes.len(), 1);
        assert_eq!(again.version, 1);

        store.append_clear(9);
        assert!(store.load(9).strokes.is_empty());
        let _ = fs::remove_dir_all(dir);
    }
}
